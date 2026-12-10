<?php

namespace App\Http\Controllers;

use App\Support\LetterTypeCatalog;
use App\Support\SubOrganizationCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GeneratedLetterController extends Controller
{
    public function index(Request $request): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization($organizationId);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'format' => ['nullable', 'string', 'max:20'],
            'category' => [
                'nullable',
                'string',
                'max:40',
                Rule::exists('letter.letter_type_categories', 'id')->where('organization_id', $organizationId),
            ],
            'letter_type_id' => [
                'nullable',
                'string',
                'max:60',
                Rule::exists('letter.letter_types', 'id')->where('organization_id', $organizationId),
            ],
            'scope' => [
                'nullable',
                'string',
                Rule::in(app(SubOrganizationCatalog::class)->selectionValues($subOrganizations)),
            ],
        ]);
        $letterQuery = DB::connection('letter')->table('generated_letters')
            ->join('letter_templates', function ($join): void {
                $join->on('letter_templates.id', '=', 'generated_letters.template_id')
                    ->on('letter_templates.organization_id', '=', 'generated_letters.organization_id');
            })
            ->leftJoin('letter_types', function ($join): void {
                $join->on('letter_types.id', '=', 'letter_templates.letter_type_id')
                    ->on('letter_types.organization_id', '=', 'letter_templates.organization_id');
            })
            ->leftJoin('letter_type_categories', function ($join): void {
                $join->on('letter_type_categories.id', '=', 'letter_types.category_id')
                    ->on('letter_type_categories.organization_id', '=', 'letter_types.organization_id');
            })
            ->leftJoin('letter_template_versions', function ($join): void {
                $join->on('letter_template_versions.id', '=', 'generated_letters.template_version_id')
                    ->on('letter_template_versions.template_id', '=', 'generated_letters.template_id')
                    ->on('letter_template_versions.organization_id', '=', 'generated_letters.organization_id');
            })
            ->where('generated_letters.organization_id', $organizationId)
            ->select([
                'generated_letters.id',
                'generated_letters.sub_organization_id',
                'generated_letters.recipient_name_snapshot',
                'generated_letters.output_format',
                'generated_letters.rendered_document_path',
                'generated_letters.generated_at',
                'generated_letters.created_by_user_id',
                'letter_templates.title as template_title',
                'letter_types.name as letter_type_name',
                'letter_type_categories.id as letter_category_id',
                'letter_type_categories.name as letter_category_name',
                'letter_template_versions.version_no',
            ]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $letterQuery->where(function ($query) use ($search): void {
                $query->where('generated_letters.recipient_name_snapshot', 'like', '%'.$search.'%')
                    ->orWhere('letter_templates.title', 'like', '%'.$search.'%')
                    ->orWhere('letter_types.name', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['format'])) {
            $letterQuery->where('generated_letters.output_format', $filters['format']);
        }

        if (! empty($filters['category'])) {
            $letterQuery->where('letter_type_categories.id', $filters['category']);
        }

        if (! empty($filters['letter_type_id'])) {
            $letterQuery->where('letter_templates.letter_type_id', $filters['letter_type_id']);
        }

        if (($filters['scope'] ?? null) === 'organization') {
            $letterQuery->whereNull('generated_letters.sub_organization_id');
        } elseif (! empty($filters['scope'])) {
            $letterQuery->where('generated_letters.sub_organization_id', $filters['scope']);
        }

        $letters = $letterQuery
            ->orderByDesc('generated_letters.generated_at')
            ->paginate(15)
            ->withQueryString();
        $subOrganizationsById = $subOrganizations->keyBy('id');
        $letters->getCollection()->transform(function (object $letter) use ($subOrganizationsById): object {
            $subOrganization = $subOrganizationsById->get($letter->sub_organization_id);
            $letter->scope_name = $letter->sub_organization_id === null
                ? __('Organization-wide')
                : ($subOrganization->name ?? __('Unavailable'));

            return $letter;
        });
        $creatorIds = $letters->getCollection()
            ->pluck('created_by_user_id')
            ->filter()
            ->unique()
            ->values();
        $creatorNames = $creatorIds->isEmpty()
            ? collect()
            : DB::connection('core')->table('users')
                ->whereIn('id', $creatorIds)
                ->pluck('name', 'id');

        $letters->getCollection()->transform(function (object $letter) use ($creatorNames): object {
            $letter->creator_name = $letter->created_by_user_id === null
                ? null
                : ($creatorNames[$letter->created_by_user_id] ?? null);

            return $letter;
        });

        $catalog = app(LetterTypeCatalog::class);
        $categories = $catalog->categories($organizationId);
        $letterTypes = $catalog->types($organizationId);

        return view('letter.generated-letters.index', compact(
            'identity',
            'letters',
            'filters',
            'categories',
            'letterTypes',
            'subOrganizations',
        ));
    }

    public function preview(Request $request, string $generatedLetter): StreamedResponse
    {
        $letter = $this->authorizedLetter($request, $generatedLetter);
        $path = $this->documentPath($letter);
        abort_unless(strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) === 'pdf', 404);

        $stream = Storage::disk('letter-private')->readStream($path);
        abort_if($stream === false, 404);

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);

            if (\is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="letter-'.$letter->id.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(Request $request, string $generatedLetter): StreamedResponse
    {
        $letter = $this->authorizedLetter($request, $generatedLetter);
        $path = $this->documentPath($letter);

        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $extension = preg_match('/^[a-z0-9]{1,10}$/D', $extension) === 1 ? $extension : 'bin';
        $stream = Storage::disk('letter-private')->readStream($path);
        abort_if($stream === false, 404);

        return response()->streamDownload(function () use ($stream): void {
            fpassthru($stream);

            if (\is_resource($stream)) {
                fclose($stream);
            }
        }, 'letter-'.$letter->id.'.'.$extension, [
            'Content-Type' => $extension === 'pdf' ? 'application/pdf' : 'application/octet-stream',
        ]);
    }

    private function authorizedLetter(Request $request, string $generatedLetter): object
    {
        $identity = $request->attributes->get('letter.identity');
        $letterQuery = DB::connection('letter')->table('generated_letters')
            ->where('organization_id', $identity['organization']['id'])
            ->where('id', $generatedLetter);
        if (! $request->user()->can('letter.generated-letters.view')) {
            $letterQuery->where('created_by_user_id', $identity['user']['id']);
        }

        $letter = $letterQuery->first(['id', 'rendered_document_path']);
        abort_if($letter === null, 404);

        return $letter;
    }

    private function documentPath(object $letter): string
    {
        $path = $letter->rendered_document_path;
        abort_unless(
            \is_string($path)
                && $path !== ''
                && ! Str::contains($path, ['..', '\\', "\0"])
                && Storage::disk('letter-private')->exists($path),
            404,
        );

        return $path;
    }
}
