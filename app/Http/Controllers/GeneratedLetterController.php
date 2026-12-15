<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\LetterDocumentRenderer;
use App\Support\LetterReferenceNumberGenerator;
use App\Support\LetterTemplateContent;
use App\Support\LetterTypeCatalog;
use App\Support\SubOrganizationCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use JsonException;
use RuntimeException;
use Throwable;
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

    public function regenerate(Request $request, string $generatedLetter): \Illuminate\Http\RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $letter = $this->authorizedLetter($request, $generatedLetter);
        abort_unless($letter->output_format === 'pdf', 409);

        $version = DB::connection('letter')->table('letter_template_versions')
            ->where('organization_id', $letter->organization_id)
            ->where('template_id', $letter->template_id)
            ->where('id', $letter->template_version_id)
            ->first(['fields', 'header_html', 'body_html', 'footer_html']);
        abort_if($version === null, 404);

        try {
            $fieldValues = json_decode($letter->field_values, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The saved letter values could not be decoded for regeneration.', previous: $exception);
        }
        if (! \is_array($fieldValues)) {
            throw new RuntimeException('The saved letter values are invalid for regeneration.');
        }
        foreach ($fieldValues as $key => $value) {
            if (! \is_string($key) || ! \is_string($value)) {
                throw new RuntimeException('The saved letter values are invalid for regeneration.');
            }
        }

        $content = app(LetterTemplateContent::class);
        $fields = $content->fieldsFromJson($version->fields);
        $headerHtml = $content->sanitizeHtml((string) ($version->header_html ?? ''), 'header_html');
        $bodyHtml = $content->sanitizeHtml((string) $version->body_html, 'body_html');
        $footerHtml = $content->sanitizeHtml((string) ($version->footer_html ?? ''), 'footer_html');
        $content->assertPublishable($headerHtml.$bodyHtml.$footerHtml, $fields);
        $usesReferenceNumber = preg_match(
            '/\{\{\s*reference_number\s*\}\}/',
            $headerHtml.$bodyHtml.$footerHtml,
        ) === 1;
        $referenceNumber = $letter->reference_number;
        $recipient = null;
        if ($usesReferenceNumber && ! \is_string($referenceNumber)) {
            abort_if($letter->recipient_membership_id === null, 409);
            $recipient = DB::connection('core')->table('memberships')
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('memberships.organization_id', $letter->organization_id)
                ->where('memberships.id', $letter->recipient_membership_id)
                ->first([
                    'memberships.sub_organization_id',
                    'memberships.id as membership_id',
                    'users.name',
                ]);
            abort_if($recipient === null, 409);
        }

        $letterConnection = DB::connection('letter');
        $newDocumentPath = 'generated-letters/'.$letter->organization_id.'/'.$letter->id.'-'.Str::ulid().'.pdf';
        $documentStored = false;
        try {
            $letterConnection->transaction(function () use (
                $letterConnection,
                $letter,
                $identity,
                $request,
                $content,
                $fields,
                $fieldValues,
                $headerHtml,
                $bodyHtml,
                $footerHtml,
                $usesReferenceNumber,
                $referenceNumber,
                $recipient,
                $newDocumentPath,
                &$documentStored,
            ): void {
                $canonicalReference = $referenceNumber;
                if ($usesReferenceNumber && ! \is_string($canonicalReference)) {
                    $issueYear = $this->issueYear($fields, $fieldValues, CarbonImmutable::parse($letter->generated_at));
                    $canonicalReference = app(LetterReferenceNumberGenerator::class)->generate(
                        $letter->organization_id,
                        (string) $recipient->membership_id,
                        $recipient->sub_organization_id === null ? null : (string) $recipient->sub_organization_id,
                        $issueYear,
                    );
                }

                $renderValues = $fieldValues;
                if (\is_string($canonicalReference)) {
                    $renderValues['reference_number'] = $this->formatReferenceNumber(
                        $canonicalReference,
                        app()->getLocale(),
                    );
                }
                $locale = app()->getLocale();
                $pdf = app(LetterDocumentRenderer::class)->renderPdf(
                    $content->render($bodyHtml, $renderValues, $fields, $locale),
                    $content->render($headerHtml, $renderValues, $fields, $locale),
                    $content->render($footerHtml, $renderValues, $fields, $locale),
                );
                $documentStored = Storage::disk('letter-private')->put($newDocumentPath, $pdf);
                if (! $documentStored) {
                    throw new RuntimeException('The regenerated PDF could not be stored.');
                }

                $letterConnection->table('generated_letters')
                    ->where('organization_id', $letter->organization_id)
                    ->where('id', $letter->id)
                    ->update([
                        'reference_number' => $canonicalReference,
                        'rendered_document_path' => $newDocumentPath,
                        'document_sha256' => hash('sha256', $pdf),
                    ]);

                AuditLog::query()->create([
                    'organization_id' => $letter->organization_id,
                    'sub_organization_id' => $letter->sub_organization_id,
                    'actor_user_id' => $identity['user']['id'],
                    'action' => 'generated_letter.regenerated',
                    'subject_type' => 'generated_letter',
                    'subject_id' => $letter->id,
                    'changes' => [
                        'reference_number' => $canonicalReference,
                        'document_sha256' => hash('sha256', $pdf),
                    ],
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            if ($documentStored) {
                Storage::disk('letter-private')->delete($newDocumentPath);
            }

            throw $exception;
        }

        if (\is_string($letter->rendered_document_path)
            && $letter->rendered_document_path !== ''
            && ! Storage::disk('letter-private')->delete($letter->rendered_document_path)) {
            Log::warning('A superseded generated-letter PDF could not be removed.', [
                'generated_letter_id' => $letter->id,
                'path' => $letter->rendered_document_path,
            ]);
        }

        return redirect()->route('generated-letters.index')
            ->with('status', __('The generated letter PDF has been regenerated.'));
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

        $letter = $letterQuery->first([
            'id',
            'organization_id',
            'sub_organization_id',
            'template_id',
            'template_version_id',
            'recipient_membership_id',
            'created_by_user_id',
            'field_values',
            'output_format',
            'reference_number',
            'rendered_document_path',
            'generated_at',
        ]);
        abort_if($letter === null, 404);

        return $letter;
    }

    /**
     * @param  list<array{key: string, label: string, type: string, required: bool}>  $fields
     * @param  array<string, string>  $values
     */
    private function issueYear(array $fields, array $values, CarbonImmutable $fallback): int
    {
        $fieldTypes = array_column($fields, 'type', 'key');
        foreach (['issue_date', 'letter_date'] as $dateKey) {
            $dateValue = $values[$dateKey] ?? null;
            if (($fieldTypes[$dateKey] ?? null) !== 'date' || ! \is_string($dateValue) || $dateValue === '') {
                continue;
            }

            $issueDate = CarbonImmutable::createFromFormat('!Y-m-d', $dateValue);
            if ($issueDate === false || $issueDate->format('Y-m-d') !== $dateValue) {
                throw new RuntimeException('The saved issue date is invalid for PDF regeneration.');
            }

            return (int) $issueDate->format('Y');
        }

        return (int) $fallback->format('Y');
    }

    private function formatReferenceNumber(string $referenceNumber, string $locale): string
    {
        $label = $locale === 'ms' ? 'Ruj. Kami: ' : 'Our Ref.: ';

        return $label.$referenceNumber;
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
