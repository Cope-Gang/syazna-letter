<?php

namespace App\Http\Controllers\Letter;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LetterTemplate;
use App\Support\LetterTemplateContent;
use App\Support\LetterTypeCatalog;
use App\Support\SubOrganizationCatalog;
use App\Support\TemplateContentUploadStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use JsonException;

class TemplateController extends Controller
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
            'status' => ['nullable', 'in:draft,published,archived'],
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
            ->select([
                'letter_templates.*',
                'letter_types.name as letter_type_name',
                'letter_type_categories.id as letter_category_id',
                'letter_type_categories.name as letter_category_name',
            ]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $templateQuery->where(function ($query) use ($search): void {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('tag', 'like', '%'.$search.'%')
                    ->orWhere('letter_types.name', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['category'])) {
            $templateQuery->where('letter_type_categories.id', $filters['category']);
        }

        if (! empty($filters['letter_type_id'])) {
            $templateQuery->where('letter_templates.letter_type_id', $filters['letter_type_id']);
        }

        if (! empty($filters['status'])) {
            $templateQuery->where('status', $filters['status']);
        }

        if (($filters['scope'] ?? null) === 'all' || ($filters['scope'] ?? null) === 'organization') {
            $templateQuery->where('letter_templates.scope', $filters['scope']);
        } elseif (! empty($filters['scope'])) {
            $templateQuery->where('letter_templates.scope', 'sub_organization')
                ->where('letter_templates.sub_organization_id', $filters['scope']);
        }

        $templateQuery->addSelect([
            'has_published_version' => DB::connection('letter')->table('letter_template_versions')
                ->selectRaw('1')
                ->whereColumn('letter_template_versions.organization_id', 'letter_templates.organization_id')
                ->whereColumn('letter_template_versions.template_id', 'letter_templates.id')
                ->where(function ($query): void {
                    $query->where('status', 'published')
                        ->orWhereNotNull('published_at');
                })
                ->limit(1),
        ]);
        $templates = $templateQuery->orderByDesc('letter_templates.updated_at')->paginate(12)->withQueryString();
        $subOrganizationsById = $subOrganizations->keyBy('id');
        $organizationName = $identity['organization']['name'];
        $templates->getCollection()->transform(function (object $template) use ($subOrganizationsById, $organizationName): object {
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

        return view('letter.templates.index', compact(
            'identity',
            'templates',
            'filters',
            'categories',
            'letterTypes',
            'subOrganizations',
        ));
    }

    public function create(Request $request): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $letterTypes = app(LetterTypeCatalog::class)->types($organizationId);
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization($organizationId, activeOnly: true);

        if ($letterTypes->isEmpty()) {
            return view('letter.templates.empty-catalog', compact('identity'));
        }

        return view('letter.templates.create', [
            'identity' => $identity,
            'tags' => $this->tagsForOrganization($identity['organization']['id']),
            'letterTypes' => $letterTypes,
            'subOrganizations' => $subOrganizations,
        ]);
    }

    public function edit(Request $request, string $template): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $letterTemplate = LetterTemplate::query()
            ->where('organization_id', $organizationId)
            ->whereKey($template)
            ->firstOrFail();
        $version = DB::connection('letter')->table('letter_template_versions')
            ->where('organization_id', $organizationId)
            ->where('template_id', $letterTemplate->getKey())
            ->orderByDesc('version_no')
            ->first();
        abort_if($version === null, 404);
        $catalog = app(LetterTypeCatalog::class);
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization(
            $organizationId,
            activeOnly: true,
            includeId: $letterTemplate->getAttribute('sub_organization_id'),
        );
        $letterTypes = $catalog->types($organizationId);
        $currentLetterTypeId = $letterTemplate->getAttribute('letter_type_id');
        if ($currentLetterTypeId && ! $letterTypes->contains('id', $currentLetterTypeId)) {
            $letterTypes->push($catalog->findForDisplay($organizationId, $currentLetterTypeId));
        }

        return view('letter.templates.edit', [
            'identity' => $identity,
            'template' => $letterTemplate,
            'version' => $version,
            'tags' => $this->tagsForOrganization($identity['organization']['id']),
            'letterTypes' => $letterTypes,
            'subOrganizations' => $subOrganizations,
            'fieldsJson' => json_encode(
                json_decode($version->fields, true, 512, JSON_THROW_ON_ERROR),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ),
        ]);
    }

    /**
     * @return Collection<int, string>
     */
    private function tagsForOrganization(string $organizationId): Collection
    {
        return LetterTemplate::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('tag')
            ->where('tag', '<>', '')
            ->distinct()
            ->orderBy('tag')
            ->pluck('tag');
    }

    public function store(Request $request, TemplateContentUploadStore $uploads): RedirectResponse|JsonResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization($organizationId, activeOnly: true);
        $input = $this->validatedTemplateInput($request, $uploads, $identity, $subOrganizations);
        $validated = $input['values'];
        $catalog = app(LetterTypeCatalog::class);
        [$scope, $subOrganizationId] = $this->templateScope($validated['scope']);
        if (! $catalog->isActive($organizationId, $validated['letter_type_id'])) {
            throw ValidationException::withMessages([
                'letter_type_id' => __('Choose an active letter type.'),
            ]);
        }
        $letterType = $catalog->find($organizationId, $validated['letter_type_id']);
        $payloadUploadIds = $input['upload_ids'];
        $resolvedContent = $uploads->resolveSections($validated, $identity);
        $content = app(LetterTemplateContent::class);
        $content->assertTemplateContentFitsRequest(
            $resolvedContent['html']['header'],
            $resolvedContent['html']['body'],
            $resolvedContent['html']['footer'],
        );
        $fields = $content->fieldsFromJson($validated['fields_json']);
        $headerHtml = $content->sanitizeHtml($resolvedContent['html']['header'], 'header_html');
        $bodyHtml = $content->sanitizeHtml($resolvedContent['html']['body'], 'body_html');
        $footerHtml = $content->sanitizeHtml($resolvedContent['html']['footer'], 'footer_html');

        DB::connection('letter')->transaction(function () use (
            $uploads,
            $resolvedContent,
            $payloadUploadIds,
            $validated,
            $letterType,
            $scope,
            $subOrganizationId,
            $identity,
            $request,
            $fields,
            $headerHtml,
            $bodyHtml,
            $footerHtml,
        ): void {
            $template = LetterTemplate::query()->create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'category' => $letterType->category_id,
                'letter_type_id' => $letterType->id,
                'tag' => $validated['tag'] ?? null,
                'organization_id' => $identity['organization']['id'],
                'sub_organization_id' => $subOrganizationId,
                'scope' => $scope,
                'status' => 'draft',
                'created_by_user_id' => $identity['user']['id'],
                'updated_by_user_id' => $identity['user']['id'],
            ]);

            $versionId = (string) Str::ulid();
            DB::connection('letter')->table('letter_template_versions')->insert([
                'id' => $versionId,
                'organization_id' => $identity['organization']['id'],
                'sub_organization_id' => $subOrganizationId,
                'template_id' => $template->getKey(),
                'version_no' => 1,
                'status' => 'draft',
                'fields' => json_encode($fields, JSON_THROW_ON_ERROR),
                'header_html' => $headerHtml,
                'body_html' => $bodyHtml,
                'footer_html' => $footerHtml,
                'created_by_user_id' => $identity['user']['id'],
                'created_at' => now(),
            ]);

            AuditLog::query()->create([
                'organization_id' => $identity['organization']['id'],
                'sub_organization_id' => $subOrganizationId,
                'actor_user_id' => $identity['user']['id'],
                'action' => 'letter_template.created',
                'subject_type' => LetterTemplate::class,
                'subject_id' => $template->getKey(),
                'changes' => [
                    'template_title' => $template->getAttribute('title'),
                    'letter_type_id' => $letterType->id,
                    'letter_type_name' => $letterType->name,
                    'scope' => $scope,
                    'sub_organization_id' => $subOrganizationId,
                    'version_id' => $versionId,
                    'version_no' => 1,
                    'after' => [
                        'title' => $template->getAttribute('title'),
                        'scope' => $scope,
                        'status' => 'draft',
                    ],
                ],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
            $uploads->deleteUploads(
                array_merge($resolvedContent['upload_ids'], $payloadUploadIds),
                $identity,
            );
        });

        return $this->saveResponse($request, 'templates.index', [], __('Draft template created.'));
    }

    public function update(
        Request $request,
        string $template,
        TemplateContentUploadStore $uploads,
    ): RedirectResponse|JsonResponse {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $existingTemplate = LetterTemplate::query()
            ->where('organization_id', $organizationId)
            ->whereKey($template)
            ->firstOrFail();
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization(
            $organizationId,
            activeOnly: true,
            includeId: $existingTemplate->getAttribute('sub_organization_id'),
        );
        $input = $this->validatedTemplateInput($request, $uploads, $identity, $subOrganizations);
        $validated = $input['values'];
        [$scope, $subOrganizationId] = $this->templateScope($validated['scope']);
        $catalog = app(LetterTypeCatalog::class);
        if (! $catalog->isActive($organizationId, $validated['letter_type_id'])
            && $existingTemplate->getAttribute('letter_type_id') !== $validated['letter_type_id']) {
            throw ValidationException::withMessages([
                'letter_type_id' => __('Choose an active letter type.'),
            ]);
        }
        $letterType = $catalog->find($organizationId, $validated['letter_type_id']);
        $payloadUploadIds = $input['upload_ids'];
        $resolvedContent = $uploads->resolveSections($validated, $identity);
        $content = app(LetterTemplateContent::class);
        $content->assertTemplateContentFitsRequest(
            $resolvedContent['html']['header'],
            $resolvedContent['html']['body'],
            $resolvedContent['html']['footer'],
        );
        $fields = $content->fieldsFromJson($validated['fields_json']);
        $headerHtml = $content->sanitizeHtml($resolvedContent['html']['header'], 'header_html');
        $bodyHtml = $content->sanitizeHtml($resolvedContent['html']['body'], 'body_html');
        $footerHtml = $content->sanitizeHtml($resolvedContent['html']['footer'], 'footer_html');
        $letter = DB::connection('letter');

        $letter->transaction(function () use (
            $uploads,
            $resolvedContent,
            $payloadUploadIds,
            $letter,
            $validated,
            $letterType,
            $scope,
            $subOrganizationId,
            $identity,
            $organizationId,
            $template,
            $fields,
            $headerHtml,
            $bodyHtml,
            $footerHtml,
            $request,
        ): void {
            $letterTemplate = LetterTemplate::query()
                ->where('organization_id', $organizationId)
                ->whereKey($template)
                ->lockForUpdate()
                ->firstOrFail();
            $version = $letter->table('letter_template_versions')
                ->where('organization_id', $organizationId)
                ->where('template_id', $letterTemplate->getKey())
                ->orderByDesc('version_no')
                ->lockForUpdate()
                ->first();
            abort_if($version === null, 404);

            if ($version->status !== 'draft') {
                $publishedVersion = $version;
                $version = (object) [
                    'id' => (string) Str::ulid(),
                    'version_no' => (int) $letter->table('letter_template_versions')
                        ->where('organization_id', $organizationId)
                        ->where('template_id', $letterTemplate->getKey())
                        ->max('version_no') + 1,
                ];
                $letter->table('letter_template_versions')->insert([
                    'id' => $version->id,
                    'organization_id' => $organizationId,
                    'sub_organization_id' => $subOrganizationId,
                    'template_id' => $letterTemplate->getKey(),
                    'version_no' => $version->version_no,
                    'status' => 'draft',
                    'fields' => json_encode($fields, JSON_THROW_ON_ERROR),
                    'font_sizes' => $publishedVersion->font_sizes,
                    'header_html' => $headerHtml,
                    'body_html' => $bodyHtml,
                    'footer_html' => $footerHtml,
                    'created_by_user_id' => $identity['user']['id'],
                    'created_at' => now(),
                ]);
            } else {
                $letter->table('letter_template_versions')
                    ->where('id', $version->id)
                    ->where('organization_id', $organizationId)
                    ->update([
                        'sub_organization_id' => $subOrganizationId,
                        'fields' => json_encode($fields, JSON_THROW_ON_ERROR),
                        'header_html' => $headerHtml,
                        'body_html' => $bodyHtml,
                        'footer_html' => $footerHtml,
                    ]);
            }

            $before = [
                'title' => $letterTemplate->getAttribute('title'),
                'letter_type_id' => $letterTemplate->getAttribute('letter_type_id'),
                'sub_organization_id' => $letterTemplate->getAttribute('sub_organization_id'),
                'scope' => $letterTemplate->getAttribute('scope'),
                'status' => $letterTemplate->getAttribute('status'),
            ];
            $letterTemplate->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'category' => $letterType->category_id,
                'letter_type_id' => $letterType->id,
                'sub_organization_id' => $subOrganizationId,
                'scope' => $scope,
                'tag' => $validated['tag'] ?? null,
                'updated_by_user_id' => $identity['user']['id'],
            ]);

            AuditLog::query()->create([
                'organization_id' => $organizationId,
                'sub_organization_id' => $subOrganizationId,
                'actor_user_id' => $identity['user']['id'],
                'action' => 'letter_template.updated',
                'subject_type' => LetterTemplate::class,
                'subject_id' => $letterTemplate->getKey(),
                'changes' => [
                    'template_title' => $validated['title'],
                    'letter_type_id' => $letterType->id,
                    'letter_type_name' => $letterType->name,
                    'sub_organization_id' => $subOrganizationId,
                    'version_id' => $version->id,
                    'version_no' => $version->version_no,
                    'before' => $before,
                    'after' => [
                        'title' => $validated['title'],
                        'letter_type_id' => $letterType->id,
                        'sub_organization_id' => $subOrganizationId,
                        'scope' => $scope,
                        'status' => $letterTemplate->getAttribute('status'),
                    ],
                ],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
            $uploads->deleteUploads(
                array_merge($resolvedContent['upload_ids'], $payloadUploadIds),
                $identity,
            );
        });

        return $this->saveResponse(
            $request,
            'templates.edit',
            ['template' => $template],
            __('Draft template saved.'),
        );
    }

    public function destroy(Request $request, string $template): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $letter = DB::connection('letter');

        $letter->transaction(function () use ($letter, $identity, $organizationId, $template, $request): void {
            $letterTemplate = LetterTemplate::query()
                ->where('organization_id', $organizationId)
                ->whereKey($template)
                ->lockForUpdate()
                ->firstOrFail();
            $hasPublishedVersion = $letter->table('letter_template_versions')
                ->where('organization_id', $organizationId)
                ->where('template_id', $letterTemplate->getKey())
                ->where(function ($query): void {
                    $query->where('status', 'published')
                        ->orWhereNotNull('published_at');
                })
                ->exists();
            $templateStatus = (string) $letterTemplate->getAttribute('status');
            abort_if(
                $templateStatus === 'published' || $hasPublishedVersion,
                409,
                __('Published templates cannot be deleted.'),
            );

            $letter->table('letter_template_versions')
                ->where('organization_id', $organizationId)
                ->where('template_id', $letterTemplate->getKey())
                ->delete();
            $letterTemplate->delete();

            AuditLog::query()->create([
                'organization_id' => $organizationId,
                'sub_organization_id' => $letterTemplate->getAttribute('sub_organization_id'),
                'actor_user_id' => $identity['user']['id'],
                'action' => 'letter_template.deleted',
                'subject_type' => LetterTemplate::class,
                'subject_id' => $letterTemplate->getKey(),
                'changes' => [
                    'template_title' => $letterTemplate->getAttribute('title'),
                    'letter_type_id' => $letterTemplate->getAttribute('letter_type_id'),
                    'sub_organization_id' => $letterTemplate->getAttribute('sub_organization_id'),
                    'before' => [
                        'title' => $letterTemplate->getAttribute('title'),
                        'status' => $templateStatus,
                    ],
                ],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('templates.index')->with('status', __('Unpublished template deleted.'));
    }

    /**
     * @param  array{user: array{id: string}, organization: array{id: string}}  $identity
     * @return array{values: array<string, mixed>, upload_ids: list<string>}
     */
    private function validatedTemplateInput(
        Request $request,
        TemplateContentUploadStore $uploads,
        array $identity,
        Collection $subOrganizations,
    ): array {
        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scope' => [
                'required',
                'string',
                Rule::in(app(SubOrganizationCatalog::class)->templateScopeValues($subOrganizations)),
            ],
            'letter_type_id' => [
                'required',
                'string',
                'max:60',
                Rule::exists('letter.letter_types', 'id')
                    ->where('organization_id', $identity['organization']['id']),
            ],
            'tag' => ['nullable', 'string', 'max:80'],
            'fields_json' => ['required', 'string', 'max:20000'],
            'header_html' => ['nullable', 'string', 'max:7000000'],
            'body_html' => ['nullable', 'string', 'max:7000000'],
            'footer_html' => ['nullable', 'string', 'max:7000000'],
            'header_html_upload_id' => ['nullable', 'uuid'],
            'body_html_upload_id' => ['nullable', 'uuid'],
            'footer_html_upload_id' => ['nullable', 'uuid'],
        ];
        $payloadUploadId = $request->query('payload_upload_id');
        if ($payloadUploadId === null) {
            return [
                'values' => $request->validate($rules),
                'upload_ids' => [],
            ];
        }

        if (! \is_string($payloadUploadId)) {
            throw ValidationException::withMessages([
                'payload_upload_id' => __('The image upload is invalid. Please try again.'),
            ]);
        }

        $payload = $uploads->resolveTemplatePayload($payloadUploadId, $identity);
        try {
            $decodedPayload = json_decode($payload['data'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'payload_upload_id' => __('The image upload is invalid. Please try again.'),
            ]);
        }

        if (! \is_array($decodedPayload) || array_is_list($decodedPayload)) {
            throw ValidationException::withMessages([
                'payload_upload_id' => __('The image upload is invalid. Please try again.'),
            ]);
        }

        return [
            'values' => Validator::make($decodedPayload, $rules)->validate(),
            'upload_ids' => [$payloadUploadId],
        ];
    }

    /**
     * @param  array<string, string>  $routeParameters
     */
    private function saveResponse(
        Request $request,
        string $route,
        array $routeParameters,
        string $message,
    ): RedirectResponse|JsonResponse {
        if (! $request->expectsJson()) {
            return redirect()->route($route, $routeParameters)->with('status', $message);
        }

        $request->session()->flash('status', $message);

        return response()->json([
            'redirect' => route($route, $routeParameters),
            'message' => $message,
        ]);
    }

    public function publish(Request $request, string $template): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $letter = DB::connection('letter');
        $content = app(LetterTemplateContent::class);

        $letter->transaction(function () use ($letter, $content, $identity, $organizationId, $template, $request): void {
            $letterTemplate = LetterTemplate::query()
                ->where('organization_id', $organizationId)
                ->whereKey($template)
                ->lockForUpdate()
                ->firstOrFail();
            $version = $letter->table('letter_template_versions')
                ->where('organization_id', $organizationId)
                ->where('template_id', $letterTemplate->getKey())
                ->where('status', 'draft')
                ->orderByDesc('version_no')
                ->lockForUpdate()
                ->first();
            abort_if($version === null, 404);

            $fields = $content->fieldsFromJson($version->fields);
            $headerHtml = $content->sanitizeHtml((string) ($version->header_html ?? ''), 'header_html');
            $bodyHtml = $content->sanitizeHtml($version->body_html, 'body_html');
            $footerHtml = $content->sanitizeHtml((string) ($version->footer_html ?? ''), 'footer_html');
            $content->assertPublishable($headerHtml.$bodyHtml.$footerHtml, $fields);

            $letter->table('letter_template_versions')
                ->where('id', $version->id)
                ->where('organization_id', $organizationId)
                ->update([
                    'sub_organization_id' => $letterTemplate->getAttribute('sub_organization_id'),
                    'fields' => json_encode($fields, JSON_THROW_ON_ERROR),
                    'header_html' => $headerHtml,
                    'body_html' => $bodyHtml,
                    'footer_html' => $footerHtml,
                    'status' => 'published',
                    'published_at' => now(),
                ]);
            $letterTemplate->update([
                'status' => 'published',
                'updated_by_user_id' => $identity['user']['id'],
            ]);

            AuditLog::query()->create([
                'organization_id' => $organizationId,
                'sub_organization_id' => $letterTemplate->getAttribute('sub_organization_id'),
                'actor_user_id' => $identity['user']['id'],
                'action' => 'letter_template.published',
                'subject_type' => LetterTemplate::class,
                'subject_id' => $letterTemplate->getKey(),
                'changes' => [
                    'template_title' => $letterTemplate->getAttribute('title'),
                    'sub_organization_id' => $letterTemplate->getAttribute('sub_organization_id'),
                    'version_id' => $version->id,
                    'version_no' => $version->version_no,
                    'before' => ['status' => $version->status],
                    'after' => ['status' => 'published'],
                ],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('templates.index')->with('status', __('Template published.'));
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function templateScope(string $selection): array
    {
        if ($selection === 'all' || $selection === 'organization') {
            return [$selection, null];
        }

        return ['sub_organization', $selection];
    }
}
