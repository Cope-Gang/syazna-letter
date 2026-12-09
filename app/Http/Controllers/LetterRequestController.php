<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LetterTemplate;
use App\Support\LetterDocumentRenderer;
use App\Support\LetterTemplateContent;
use App\Support\LetterTypeCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class LetterRequestController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:40', 'exists:letter.letter_type_categories,id'],
            'letter_type_id' => ['nullable', 'string', 'max:60', 'exists:letter.letter_types,id'],
        ]);
        $identity = $request->attributes->get('letter.identity');
        $templateQuery = LetterTemplate::query()
            ->leftJoin('letter_types', 'letter_types.id', '=', 'letter_templates.letter_type_id')
            ->leftJoin('letter_type_categories', 'letter_type_categories.id', '=', 'letter_types.category_id')
            ->where('letter_templates.organization_id', $identity['organization']['id'])
            ->where('status', 'published')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('letter_template_versions')
                    ->whereColumn('letter_template_versions.template_id', 'letter_templates.id')
                    ->whereColumn('letter_template_versions.organization_id', 'letter_templates.organization_id')
                    ->where('letter_template_versions.status', 'published');
            })
            ->select([
                'letter_templates.id',
                'letter_templates.title',
                'letter_templates.description',
                'letter_types.name as letter_type_name',
                'letter_type_categories.id as letter_category_id',
                'letter_type_categories.name as letter_category_name',
            ]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $templateQuery->where(function ($query) use ($search): void {
                $query->where('letter_templates.title', 'like', '%'.$search.'%')
                    ->orWhere('letter_templates.description', 'like', '%'.$search.'%')
                    ->orWhere('letter_types.name', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['category'])) {
            $templateQuery->where('letter_type_categories.id', $filters['category']);
        }

        if (! empty($filters['letter_type_id'])) {
            $templateQuery->where('letter_templates.letter_type_id', $filters['letter_type_id']);
        }

        $templates = $templateQuery->orderBy('letter_templates.title')->get();
        $catalog = app(LetterTypeCatalog::class);
        $categories = $catalog->categories();
        $letterTypes = $catalog->types();

        return view('letter.requests.index', compact('identity', 'templates', 'filters', 'categories', 'letterTypes'));
    }

    public function create(Request $request, string $template): View
    {
        [$identity, $letterTemplate, $version] = $this->publishedVersion($request, $template);
        $fields = app(LetterTemplateContent::class)->fieldsFromJson($version->fields);
        $recipients = DB::connection('core')->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $identity['organization']['id'])
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->orderBy('users.name')
            ->get([
                'memberships.id as membership_id',
                'users.name',
                'users.email',
            ]);

        return view('letter.requests.create', compact('identity', 'letterTemplate', 'version', 'fields', 'recipients'));
    }

    public function store(Request $request, string $template): RedirectResponse
    {
        $validated = $request->validate([
            'template_version_id' => ['required', 'string', 'regex:/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD'],
            'field_values' => ['nullable', 'array'],
        ]);
        [$identity, $letterTemplate, $version] = $this->publishedVersion(
            $request,
            $template,
            $validated['template_version_id'],
        );

        $membershipId = $identity['membership']['id'] ?? null;
        $superAdminWithoutMembership = ($identity['user']['is_super_admin'] ?? false) === true
            && $membershipId === null;
        abort_unless(\is_string($membershipId) || $superAdminWithoutMembership, 403);
        $organizationId = $identity['organization']['id'];
        $core = DB::connection('core');
        if (\is_string($membershipId)) {
            $requester = $core->table('memberships')
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('memberships.id', $membershipId)
                ->where('memberships.organization_id', $organizationId)
                ->where('memberships.status', 'active')
                ->where('users.status', 'active')
                ->first([
                    'memberships.id as membership_id',
                    'memberships.user_id',
                ]);
            abort_if($requester === null, 403);
        }

        $content = app(LetterTemplateContent::class);
        $fields = $content->fieldsFromJson($version->fields);
        $fieldValuesInput = $request->input('field_values', []) ?? [];
        if (! \is_array($fieldValuesInput)) {
            throw ValidationException::withMessages([
                'field_values' => __('Enter values for the template fields.'),
            ]);
        }

        $recipientMembershipId = $fieldValuesInput['recipient_name'] ?? null;
        if (! \is_string($recipientMembershipId) || trim($recipientMembershipId) === '') {
            throw ValidationException::withMessages([
                'field_values.recipient_name' => __('This field is required.'),
            ]);
        }

        $recipient = $core->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.id', $recipientMembershipId)
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->first([
                'memberships.id as membership_id',
                'users.name',
            ]);
        if ($recipient === null) {
            throw ValidationException::withMessages([
                'field_values.recipient_name' => __('Choose an active recipient from this organization.'),
            ]);
        }
        $recipientMembershipId = (string) $recipient->membership_id;
        $fieldValuesInput['recipient_name'] = $recipient->name;
        $fieldValues = $content->validatedValues($fields, $fieldValuesInput);
        $headerHtml = $content->sanitizeHtml((string) ($version->header_html ?? ''), 'header_html');
        $bodyHtml = $content->sanitizeHtml($version->body_html, 'body_html');
        $footerHtml = $content->sanitizeHtml((string) ($version->footer_html ?? ''), 'footer_html');
        $content->assertPublishable($headerHtml.$bodyHtml.$footerHtml, $fields);
        $renderedHeaderHtml = $content->render($headerHtml, $fieldValues);
        $renderedBodyHtml = $content->render($bodyHtml, $fieldValues);
        $renderedFooterHtml = $content->render($footerHtml, $fieldValues);

        $letter = DB::connection('letter');
        $pdf = app(LetterDocumentRenderer::class)->renderPdf(
            $renderedBodyHtml,
            $renderedHeaderHtml,
            $renderedFooterHtml,
        );
        $generatedLetterId = (string) Str::ulid();
        $now = now();
        $recipientName = $fieldValues['recipient_name'];
        $documentPath = 'generated-letters/'.$organizationId.'/'.$generatedLetterId.'.pdf';
        $documentStored = false;

        try {
            $documentStored = Storage::disk('letter-private')->put($documentPath, $pdf);
            if (! $documentStored) {
                throw new RuntimeException('The generated PDF could not be stored.');
            }

            $letter->transaction(function () use (
                $letter,
                $identity,
                $letterTemplate,
                $version,
                $recipientMembershipId,
                $fieldValues,
                $generatedLetterId,
                $now,
                $recipientName,
                $documentPath,
                $pdf,
                $request,
            ): void {
                $letter->table('generated_letters')->insert([
                    'id' => $generatedLetterId,
                    'organization_id' => $identity['organization']['id'],
                    'request_id' => null,
                    'template_id' => $letterTemplate->getKey(),
                    'template_version_id' => $version->id,
                    'recipient_membership_id' => $recipientMembershipId,
                    'created_by_user_id' => $identity['user']['id'],
                    'recipient_name_snapshot' => $recipientName,
                    'recipient_snapshot' => null,
                    'field_values' => json_encode($fieldValues, JSON_THROW_ON_ERROR),
                    'output_format' => 'pdf',
                    'rendered_document_path' => $documentPath,
                    'document_sha256' => hash('sha256', $pdf),
                    'generated_at' => $now,
                    'created_at' => $now,
                ]);

                AuditLog::query()->create([
                    'organization_id' => $identity['organization']['id'],
                    'actor_user_id' => $identity['user']['id'],
                    'action' => 'generated_letter.created',
                    'subject_type' => 'generated_letter',
                    'subject_id' => $generatedLetterId,
                    'changes' => [
                        'template_title' => $letterTemplate->getAttribute('title'),
                        'template_id' => $letterTemplate->getKey(),
                        'template_version_id' => $version->id,
                        'version_no' => $version->version_no,
                        'recipient_membership_id' => $recipientMembershipId,
                        'recipient_name' => $recipientName,
                        'output_format' => 'pdf',
                    ],
                    'ip_address' => $request->ip(),
                    'created_at' => $now,
                ]);
            });
        } catch (Throwable $exception) {
            if ($documentStored) {
                Storage::disk('letter-private')->delete($documentPath);
            }

            throw $exception;
        }

        return redirect()
            ->route('generated-letters.download', $generatedLetterId)
            ->with('status', __('Your letter has been generated.'));
    }

    /**
     * @return array{array<string, mixed>, LetterTemplate, object}
     */
    private function publishedVersion(Request $request, string $template, ?string $versionId = null): array
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $letterTemplate = LetterTemplate::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'published')
            ->whereKey($template)
            ->firstOrFail();
        $versionQuery = DB::connection('letter')->table('letter_template_versions')
            ->where('organization_id', $organizationId)
            ->where('template_id', $letterTemplate->getKey())
            ->where('status', 'published');

        if ($versionId !== null) {
            $versionQuery->where('id', $versionId);
        } else {
            $versionQuery->orderByDesc('version_no');
        }

        $version = $versionQuery->first();
        abort_if($version === null, 404);

        return [$identity, $letterTemplate, $version];
    }
}
