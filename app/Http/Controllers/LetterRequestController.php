<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LetterTemplate;
use App\Support\LetterDocumentRenderer;
use App\Support\LetterPermissions;
use App\Support\LetterReferenceNumberGenerator;
use App\Support\LetterTemplateContent;
use App\Support\LetterTypeCatalog;
use App\Support\SubOrganizationCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class LetterRequestController extends Controller
{
    public function index(Request $request): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization($organizationId);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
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
                Rule::in(app(SubOrganizationCatalog::class)->templateScopeValues($subOrganizations)),
            ],
        ]);
        $templateQuery = LetterTemplate::query()
            ->leftJoin('letter_types', function ($join): void {
                $join->on('letter_types.id', '=', 'letter_templates.letter_type_id')
                    ->on('letter_types.organization_id', '=', 'letter_templates.organization_id');
            })
            ->leftJoin('letter_type_categories', function ($join): void {
                $join->on('letter_type_categories.id', '=', 'letter_types.category_id')
                    ->on('letter_type_categories.organization_id', '=', 'letter_types.organization_id');
            })
            ->where('letter_templates.organization_id', $organizationId)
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
                'letter_templates.scope',
                'letter_templates.sub_organization_id',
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

        if (($filters['scope'] ?? null) === 'all' || ($filters['scope'] ?? null) === 'organization') {
            $templateQuery->where('letter_templates.scope', $filters['scope']);
        } elseif (! empty($filters['scope'])) {
            $templateQuery->where('letter_templates.scope', 'sub_organization')
                ->where('letter_templates.sub_organization_id', $filters['scope']);
        }

        $templates = $templateQuery->orderBy('letter_templates.title')->get();
        $subOrganizationsById = $subOrganizations->keyBy('id');
        $organizationName = $identity['organization']['name'];
        $templates->transform(function (object $template) use ($subOrganizationsById, $organizationName): object {
            $subOrganization = $subOrganizationsById->get($template->sub_organization_id);
            $template->scope_name = match ($template->scope) {
                'all' => __('All of :organization', ['organization' => $organizationName]),
                'organization' => __('Only :organization', ['organization' => $organizationName]),
                default => $subOrganization->name ?? __('Unavailable'),
            };

            return $template;
        });
        $catalog = app(LetterTypeCatalog::class);
        $categories = $catalog->categories($organizationId);
        $letterTypes = $catalog->types($organizationId);

        return view('letter.requests.index', compact(
            'identity',
            'templates',
            'filters',
            'categories',
            'letterTypes',
            'subOrganizations',
        ));
    }

    public function create(Request $request, string $template): View
    {
        [$identity, $letterTemplate, $version] = $this->publishedVersion($request, $template);
        $content = app(LetterTemplateContent::class);
        $previewSections = [
            'header' => $content->sanitizeHtml((string) ($version->header_html ?? ''), 'header_html'),
            'body' => $content->sanitizeHtml((string) $version->body_html, 'body_html'),
            'footer' => $content->sanitizeHtml((string) ($version->footer_html ?? ''), 'footer_html'),
        ];
        $templateFields = $content->fieldsFromJson($version->fields);
        $fields = $content->fieldsForRequest(
            $templateFields,
            $previewSections['header'].$previewSections['body'].$previewSections['footer'],
        );
        $memberDataFieldTypes = $content->memberDataFieldTypes();
        $memberDataFields = [];
        $recipientDataFields = [];
        foreach ($fields as $field) {
            $sourceKey = $content->memberDataFieldSourceKey($field['key']);
            if ($sourceKey !== null) {
                $recipientDataFields[$field['key']] = $sourceKey;
                if ($field['key'] === $sourceKey) {
                    $memberDataFields[$field['key']] = $memberDataFieldTypes[$sourceKey];
                }
            }
        }
        $templateScope = $letterTemplate->getAttribute('scope');
        $templateSubOrganizationId = $letterTemplate->getAttribute('sub_organization_id');
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization(
            $identity['organization']['id'],
            activeOnly: true,
            includeId: $templateScope === 'sub_organization' ? $templateSubOrganizationId : null,
        );
        $defaultSubOrganizationId = match ($templateScope) {
            'organization' => 'organization',
            'sub_organization' => $templateSubOrganizationId,
            default => $identity['membership']['sub_organization_id'] ?? 'organization',
        };
        if ($defaultSubOrganizationId !== 'organization'
            && ! $subOrganizations->contains('id', $defaultSubOrganizationId)) {
            $defaultSubOrganizationId = 'organization';
        }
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

        return view('letter.requests.create', compact(
            'identity',
            'letterTemplate',
            'version',
            'previewSections',
            'fields',
            'memberDataFields',
            'recipientDataFields',
            'recipients',
            'subOrganizations',
            'defaultSubOrganizationId',
        ));
    }

    public function recipientData(Request $request, string $template): JsonResponse
    {
        $validated = $request->validate([
            'template_version_id' => ['required', 'string', 'regex:/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD'],
            'recipient_membership_id' => ['required', 'string', 'regex:/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD'],
        ]);
        [$identity, , $version] = $this->publishedVersion(
            $request,
            $template,
            $validated['template_version_id'],
        );
        $content = app(LetterTemplateContent::class);
        $fields = $content->fieldsForRequest(
            $content->fieldsFromJson($version->fields),
            (string) ($version->header_html ?? '').$version->body_html.(string) ($version->footer_html ?? ''),
        );
        $memberDataKeys = array_values(array_filter(
            array_column($fields, 'key'),
            static fn (string $key): bool => $content->memberDataFieldSourceKey($key) !== null,
        ));
        if ($memberDataKeys === []) {
            return response()->json(['values' => []]);
        }

        $recipient = $this->activeRecipient(
            $identity['organization']['id'],
            $validated['recipient_membership_id'],
        );
        if ($recipient === null) {
            throw ValidationException::withMessages([
                'recipient_membership_id' => __('Choose an active recipient from this organization.'),
            ]);
        }

        return response()->json([
            'values' => $this->recipientMemberDataValues($recipient, $memberDataKeys),
        ]);
    }

    public function store(Request $request, string $template): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $validated = $request->validate([
            'template_version_id' => ['required', 'string', 'regex:/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD'],
        ]);
        [$identity, $letterTemplate, $version] = $this->publishedVersion(
            $request,
            $template,
            $validated['template_version_id'],
        );
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization(
            $identity['organization']['id'],
            activeOnly: true,
            includeId: $letterTemplate->getAttribute('scope') === 'sub_organization'
                ? $letterTemplate->getAttribute('sub_organization_id')
                : null,
        );
        $allowedScopes = match ($letterTemplate->getAttribute('scope')) {
            'organization' => ['organization'],
            'sub_organization' => [$letterTemplate->getAttribute('sub_organization_id')],
            default => app(SubOrganizationCatalog::class)->selectionValues($subOrganizations),
        };
        $validated += $request->validate([
            'sub_organization_id' => ['required', 'string', Rule::in($allowedScopes)],
            'field_values' => ['nullable', 'array'],
        ]);

        $membershipId = $identity['membership']['id'] ?? null;
        $globalAdministratorWithoutMembership = app(LetterPermissions::class)->isGlobalAdministrator($identity)
            && $membershipId === null;
        abort_unless(\is_string($membershipId) || $globalAdministratorWithoutMembership, 403);
        $organizationId = $identity['organization']['id'];
        $subOrganizationId = $validated['sub_organization_id'] === 'organization'
            ? null
            : $validated['sub_organization_id'];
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
        $templateFields = $content->fieldsFromJson($version->fields);
        $fields = $content->fieldsForRequest(
            $templateFields,
            (string) ($version->header_html ?? '').$version->body_html.(string) ($version->footer_html ?? ''),
        );
        $fieldValuesInput = $request->input('field_values', []) ?? [];
        if (! \is_array($fieldValuesInput)) {
            throw ValidationException::withMessages([
                'field_values' => __('Enter values for the template fields.'),
            ]);
        }

        $recipient = null;
        $recipientMembershipId = null;
        $recipientSelection = $fieldValuesInput['recipient_name'] ?? null;
        if (\array_key_exists('recipient_name', $fieldValuesInput)
            && $recipientSelection !== null
            && ! \is_string($recipientSelection)) {
            throw ValidationException::withMessages([
                'field_values.recipient_name' => __('Enter a valid value.'),
            ]);
        }
        if (\is_string($recipientSelection) && trim($recipientSelection) !== '') {
            $recipient = $this->activeRecipient($organizationId, trim($recipientSelection));
            if ($recipient === null) {
                throw ValidationException::withMessages([
                    'field_values.recipient_name' => __('Choose an active recipient from this organization.'),
                ]);
            }

            $recipientMembershipId = (string) $recipient->membership_id;
            $fieldValuesInput['recipient_name'] = $recipient->name;
            foreach ($this->recipientMemberDataValues($recipient, array_column($fields, 'key')) as $key => $value) {
                $fieldValuesInput[$key] = $value;
            }
        }
        $fieldValues = $content->validatedValues($fields, $fieldValuesInput);
        $headerHtml = $content->sanitizeHtml((string) ($version->header_html ?? ''), 'header_html');
        $bodyHtml = $content->sanitizeHtml($version->body_html, 'body_html');
        $footerHtml = $content->sanitizeHtml((string) ($version->footer_html ?? ''), 'footer_html');
        $content->assertPublishable($headerHtml.$bodyHtml.$footerHtml, $templateFields);
        $letter = DB::connection('letter');
        $usesReferenceNumber = preg_match('/\{\{\s*reference_number\s*\}\}/', $headerHtml.$bodyHtml.$footerHtml) === 1;
        if ($usesReferenceNumber && ($recipient === null || $recipientMembershipId === null)) {
            throw ValidationException::withMessages([
                'field_values.recipient_name' => __('This field is required.'),
            ]);
        }
        $generatedLetterId = (string) Str::ulid();
        $now = now();
        $recipientName = $fieldValues['recipient_name'] ?? null;
        $documentPath = 'generated-letters/'.$organizationId.'/'.$generatedLetterId.'.pdf';
        $documentStored = false;

        try {
            $letter->transaction(function () use (
                $letter,
                $identity,
                $letterTemplate,
                $version,
                $recipientMembershipId,
                $fieldValues,
                $generatedLetterId,
                $subOrganizationId,
                $now,
                $recipientName,
                $documentPath,
                $request,
                $content,
                $headerHtml,
                $bodyHtml,
                $footerHtml,
                $templateFields,
                $fields,
                $usesReferenceNumber,
                $recipient,
                &$documentStored,
            ): void {
                $renderValues = $fieldValues;
                $referenceNumber = null;
                if ($usesReferenceNumber) {
                    if ($recipient === null || $recipientMembershipId === null) {
                        throw ValidationException::withMessages([
                            'field_values.recipient_name' => __('This field is required.'),
                        ]);
                    }

                    $referenceNumber = app(LetterReferenceNumberGenerator::class)->generate(
                        $identity['organization']['id'],
                        $recipientMembershipId,
                        $recipient->sub_organization_id === null ? null : (string) $recipient->sub_organization_id,
                        $this->issueYear($fields, $fieldValues, CarbonImmutable::instance($now)),
                    );
                    $renderValues['reference_number'] = $this->formatReferenceNumber(
                        $referenceNumber,
                        app()->getLocale(),
                    );
                }

                $locale = app()->getLocale();
                $renderedHeaderHtml = $content->render($headerHtml, $renderValues, $templateFields, $locale);
                $renderedBodyHtml = $content->render($bodyHtml, $renderValues, $templateFields, $locale);
                $renderedFooterHtml = $content->render($footerHtml, $renderValues, $templateFields, $locale);
                $pdf = app(LetterDocumentRenderer::class)->renderPdf(
                    $renderedBodyHtml,
                    $renderedHeaderHtml,
                    $renderedFooterHtml,
                );
                $documentStored = Storage::disk('letter-private')->put($documentPath, $pdf);
                if (! $documentStored) {
                    throw new RuntimeException('The generated PDF could not be stored.');
                }

                $letter->table('generated_letters')->insert([
                    'id' => $generatedLetterId,
                    'organization_id' => $identity['organization']['id'],
                    'sub_organization_id' => $subOrganizationId,
                    'request_id' => null,
                    'template_id' => $letterTemplate->getKey(),
                    'template_version_id' => $version->id,
                    'recipient_membership_id' => $recipientMembershipId,
                    'created_by_user_id' => $identity['user']['id'],
                    'recipient_name_snapshot' => $recipientName,
                    'recipient_snapshot' => null,
                    'field_values' => json_encode($fieldValues, JSON_THROW_ON_ERROR),
                    'reference_number' => $referenceNumber,
                    'output_format' => 'pdf',
                    'rendered_document_path' => $documentPath,
                    'document_sha256' => hash('sha256', $pdf),
                    'generated_at' => $now,
                    'created_at' => $now,
                ]);

                $auditChanges = [
                    'template_title' => $letterTemplate->getAttribute('title'),
                    'template_id' => $letterTemplate->getKey(),
                    'template_version_id' => $version->id,
                    'version_no' => $version->version_no,
                ];
                if ($recipientMembershipId !== null) {
                    $auditChanges['recipient_membership_id'] = $recipientMembershipId;
                    $auditChanges['recipient_name'] = $recipientName;
                }
                $auditChanges['output_format'] = 'pdf';
                if ($referenceNumber !== null) {
                    $auditChanges['reference_number'] = $referenceNumber;
                }

                AuditLog::query()->create([
                    'organization_id' => $identity['organization']['id'],
                    'sub_organization_id' => $subOrganizationId,
                    'actor_user_id' => $identity['user']['id'],
                    'action' => 'generated_letter.created',
                    'subject_type' => 'generated_letter',
                    'subject_id' => $generatedLetterId,
                    'changes' => $auditChanges,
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

    private function activeRecipient(string $organizationId, string $membershipId): ?object
    {
        return DB::connection('core')->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->leftJoin('departments', function ($join): void {
                $join->on('departments.id', '=', 'memberships.department_id')
                    ->on('departments.organization_id', '=', 'memberships.organization_id');
            })
            ->leftJoin('job_titles', function ($join): void {
                $join->on('job_titles.id', '=', 'memberships.job_title_id')
                    ->on('job_titles.organization_id', '=', 'memberships.organization_id');
            })
            ->where('memberships.id', $membershipId)
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->first([
                'memberships.id as membership_id',
                'memberships.sub_organization_id',
                'users.name',
                'memberships.employee_no',
                DB::raw('COALESCE(job_titles.name, memberships.job_title) as job_title'),
                'departments.name as department',
                'memberships.probation_end_date',
                'memberships.join_date',
                'memberships.gender',
                'memberships.marital_status',
                'memberships.home_address',
                'memberships.address_line_1',
                'memberships.address_line_2',
                'memberships.address_line_3',
                'memberships.last_working_date',
                'memberships.phone_number',
                'memberships.identification_number',
            ]);
    }

    /**
     * @param  list<string>  $fieldKeys
     * @return array<string, string>
     */
    private function recipientMemberDataValues(object $recipient, array $fieldKeys): array
    {
        $content = app(LetterTemplateContent::class);
        $values = [];

        foreach ($fieldKeys as $key) {
            $sourceKey = $content->memberDataFieldSourceKey($key);
            if ($sourceKey === null) {
                continue;
            }

            $value = (string) ($recipient->{$sourceKey} ?? '');
            if ($sourceKey !== $key && trim($value) === '') {
                continue;
            }

            $values[$key] = match ($sourceKey) {
                'gender' => match ($value) {
                    'male' => __('Male'),
                    'female' => __('Female'),
                    default => $value,
                },
                'marital_status' => match ($value) {
                    'single' => __('Single'),
                    'married' => __('Married'),
                    'divorced' => __('Divorced'),
                    'widowed' => __('Widowed'),
                    default => $value,
                },
                default => $value,
            };
        }

        return $values;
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
                throw new \LogicException('Validated issue dates must use the Y-m-d format.');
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
}
