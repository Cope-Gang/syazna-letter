<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\LetterEntityCodeResolver;
use App\Support\LetterPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class OrganizationsController extends Controller
{
    public function index(Request $request): View
    {
        $identity = $this->globalAdministratorIdentity($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'industry' => ['nullable', 'string', 'max:100'],
            'plan' => ['nullable', 'in:outsourcing,standalone'],
        ]);
        $core = DB::connection('core');
        $states = $core->table('states')
            ->where('country_code', 'MY')
            ->orderBy('name')
            ->get(['code', 'name']);
        $stateByCode = $states->keyBy('code');

        $organizations = $core->table('organizations')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'slug',
                'industry',
                'status',
                'plan',
                'default_locale',
                'require_2fa_for_admin_hr',
                'state_code',
            ]);

        $organizationStates = $core->table('organization_states')
            ->join('states', 'states.code', '=', 'organization_states.state_code')
            ->orderBy('states.name')
            ->get([
                'organization_states.organization_id',
                'states.code',
                'states.name',
            ])
            ->groupBy('organization_id');

        $subsidiaries = $core->table('sub_organizations')
            ->orderBy('name')
            ->get([
                'id',
                'organization_id',
                'name',
                'slug',
                'industry',
                'status',
                'plan',
                'default_locale',
                'require_2fa_for_admin_hr',
            ]);
        $subsidiaryStates = $subsidiaries->isEmpty()
            ? collect()
            : $core->table('sub_organization_states')
                ->join('states', 'states.code', '=', 'sub_organization_states.state_code')
                ->orderBy('states.name')
                ->get([
                    'sub_organization_states.sub_organization_id',
                    'states.code',
                    'states.name',
                ])
                ->groupBy('sub_organization_id');
        $subsidiariesByOrganization = $subsidiaries->groupBy('organization_id');
        $entityCodes = app(LetterEntityCodeResolver::class)->allCodes();

        foreach ($organizations as $organization) {
            $organization->letter_entity_code = $entityCodes['organization:'.$organization->id]
                ?? throw new RuntimeException('An organization is missing its generated reference code.');
            $organization->states = $organizationStates->get($organization->id, collect());
            if ($organization->states->isEmpty() && $stateByCode->has($organization->state_code)) {
                $organization->states = collect([$stateByCode->get($organization->state_code)]);
            }

            $organization->subsidiaries = $subsidiariesByOrganization
                ->get($organization->id, collect())
                ->each(function ($subsidiary) use ($subsidiaryStates, $stateByCode, $entityCodes): void {
                    $subsidiary->letter_entity_code = $entityCodes['sub_organization:'.$subsidiary->id]
                        ?? throw new RuntimeException('A subsidiary is missing its generated reference code.');
                    $subsidiary->states = $subsidiaryStates->get($subsidiary->id, collect());
                    if ($subsidiary->states->isEmpty() && $stateByCode->has($subsidiary->state_code ?? null)) {
                        $subsidiary->states = collect([$stateByCode->get($subsidiary->state_code)]);
                    }
                });
        }

        $industries = $organizations->pluck('industry')
            ->filter(static fn ($industry): bool => \is_string($industry) && trim($industry) !== '')
            ->unique(static fn ($industry): string => Str::lower(trim($industry)))
            ->sortBy(static fn ($industry): string => Str::lower(trim($industry)))
            ->values();
        $organizationId = $request->query('organization_id');
        $editingOrganization = $organizations->firstWhere('id', $organizationId);
        $editingSubsidiary = $editingOrganization?->subsidiaries
            ->firstWhere('id', $request->query('sub_organization_id'));
        $drawer = $request->query('drawer');
        $errors = $request->session()->get('errors');
        $organizations = $this->filterOrganizations($organizations, $filters);
        $hasFilters = collect($filters)->contains(static fn ($value): bool => $value !== null && $value !== '');

        return view('letter.syazna.organizations.index', [
            'identity' => $identity,
            'organizations' => $organizations,
            'industries' => $industries,
            'filters' => $filters,
            'hasFilters' => $hasFilters,
            'states' => $states,
            'editingOrganization' => $editingOrganization,
            'editingSubsidiary' => $editingSubsidiary,
            'drawerOpen' => \in_array($drawer, [
                'create',
                'edit',
                'subsidiary-create',
                'subsidiary-edit',
            ], true) || $errors && $errors->any(),
            'organizationStep' => $errors && ($errors->has('state_codes') || $errors->has('state_codes.*') || $errors->has('status'))
                ? 2
                : ($errors && ($errors->has('plan') || $errors->has('require_2fa_for_admin_hr')) ? 3 : 1),
            'subsidiaryStep' => $errors && ($errors->has('sub_status') || $errors->has('sub_state_codes') || $errors->has('sub_state_codes.*'))
                ? 2
                : ($errors && $errors->has('sub_require_2fa') ? 3 : 1),
        ]);
    }

    /**
     * @param  Collection<int, \stdClass>  $organizations
     * @param  array{search?: string|null, status?: string|null, industry?: string|null, plan?: string|null}  $filters
     * @return Collection<int, \stdClass>
     */
    private function filterOrganizations(Collection $organizations, array $filters): Collection
    {
        $search = trim($filters['search'] ?? '');

        return $organizations->filter(function (object $organization) use ($filters, $search): bool {
            if (! empty($filters['status']) && $organization->status !== $filters['status']) {
                return false;
            }
            if (! empty($filters['industry'])
                && Str::lower((string) $organization->industry) !== Str::lower($filters['industry'])) {
                return false;
            }
            if (! empty($filters['plan']) && $organization->plan !== $filters['plan']) {
                return false;
            }

            $organization->visible_subsidiaries = $organization->subsidiaries;
            if ($search === '' || $this->matchesOrganizationSearch($organization, $search)) {
                return true;
            }

            $organization->visible_subsidiaries = $organization->subsidiaries
                ->filter(fn (object $subsidiary): bool => $this->matchesOrganizationSearch($subsidiary, $search))
                ->values();

            return $organization->visible_subsidiaries->isNotEmpty();
        })->values();
    }

    private function matchesOrganizationSearch(object $entity, string $search): bool
    {
        foreach (['name', 'slug', 'industry', 'letter_entity_code'] as $field) {
            if (Str::contains((string) ($entity->{$field} ?? ''), $search, true)) {
                return true;
            }
        }

        return false;
    }

    public function store(Request $request): RedirectResponse
    {
        $identity = $this->globalAdministratorIdentity($request);
        $validated = $request->validate($this->organizationRules());
        $name = trim($validated['name']);
        $slug = filled($validated['slug'] ?? null)
            ? trim($validated['slug'])
            : Str::slug($name);

        if ($name === '') {
            throw ValidationException::withMessages(['name' => __('Enter an organization name.')]);
        }
        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => __('Enter a name that can be used to create an organization slug.')]);
        }

        $core = DB::connection('core');
        if ($core->table('organizations')->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => __('An organization with this slug already exists.')]);
        }

        $organizationId = (string) Str::ulid();
        $now = now();
        $organization = [
            'id' => $organizationId,
            'name' => $name,
            'slug' => $slug,
            'industry' => filled($validated['industry'] ?? null) ? trim($validated['industry']) : null,
            'status' => $validated['status'],
            'plan' => $validated['plan'],
            'require_2fa_for_admin_hr' => $validated['require_2fa_for_admin_hr'],
            'state_code' => $validated['state_codes'][0],
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $core->transaction(function () use ($core, $organization, $organizationId, $validated): void {
            app(LetterEntityCodeResolver::class)->allocateForOrganization($organizationId, $organization['slug']);
            $core->table('organizations')->insert($organization);
            $this->syncStateCodes($core, 'organization_states', 'organization_id', $organizationId, $validated['state_codes']);
        });

        $this->recordAudit($request, $identity, $organizationId, 'organization.created', $organization, [
            'after' => $organization + ['state_codes' => $validated['state_codes']],
        ]);

        return redirect()->route('syazna.organizations.index')
            ->with('status', __('Organization created. Select it from the organization switcher to manage its workspace.'));
    }

    public function update(Request $request, string $organizationId): RedirectResponse
    {
        $identity = $this->globalAdministratorIdentity($request);
        $core = DB::connection('core');
        $organization = $core->table('organizations')->where('id', $organizationId)->firstOrFail();
        $validated = $request->validate($this->organizationRules($organizationId));
        $name = trim($validated['name']);
        $slug = filled($validated['slug'] ?? null)
            ? trim($validated['slug'])
            : Str::slug($name);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => __('Enter an organization name.')]);
        }
        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => __('Enter a name that can be used to create an organization slug.')]);
        }
        if ($core->table('organizations')->where('slug', $slug)->where('id', '!=', $organizationId)->exists()) {
            throw ValidationException::withMessages(['slug' => __('An organization with this slug already exists.')]);
        }

        $before = (array) $organization;
        $before['state_codes'] = $core->table('organization_states')
            ->where('organization_id', $organizationId)
            ->pluck('state_code')
            ->all();
        $after = [
            'name' => $name,
            'slug' => $slug,
            'industry' => filled($validated['industry'] ?? null) ? trim($validated['industry']) : null,
            'status' => $validated['status'],
            'plan' => $validated['plan'],
            'require_2fa_for_admin_hr' => $validated['require_2fa_for_admin_hr'],
            'state_code' => $validated['state_codes'][0],
            'updated_at' => now(),
        ];

        $core->transaction(function () use ($core, $organizationId, $after, $validated): void {
            app(LetterEntityCodeResolver::class)->allocateForOrganization($organizationId, $after['slug']);
            $core->table('organizations')->where('id', $organizationId)->update($after);
            $this->syncStateCodes($core, 'organization_states', 'organization_id', $organizationId, $validated['state_codes']);
        });

        $this->recordAudit($request, $identity, $organizationId, 'organization.updated', [
            'id' => $organizationId,
            ...$after,
        ], ['before' => $before, 'after' => $after + ['state_codes' => $validated['state_codes']]]);
        if ((bool) $organization->require_2fa_for_admin_hr !== (bool) $after['require_2fa_for_admin_hr']) {
            $this->recordAudit($request, $identity, $organizationId, 'organization.2fa_policy_updated', [
                'id' => $organizationId,
            ], [
                'before' => ['require_2fa_for_admin_hr' => (bool) $organization->require_2fa_for_admin_hr],
                'after' => ['require_2fa_for_admin_hr' => (bool) $after['require_2fa_for_admin_hr']],
            ]);
        }
        if ($after['status'] === 'inactive') {
            $this->forgetInactiveOrganizationSelection($request, $organizationId);
        }

        return redirect()->route('syazna.organizations.index')
            ->with('status', __('Organization details updated.'));
    }

    public function toggleStatus(Request $request, string $organizationId): RedirectResponse
    {
        $identity = $this->globalAdministratorIdentity($request);
        $core = DB::connection('core');
        $organization = $core->table('organizations')->where('id', $organizationId)->firstOrFail();
        $status = $organization->status === 'active' ? 'inactive' : 'active';
        $core->table('organizations')->where('id', $organizationId)->update([
            'status' => $status,
            'updated_at' => now(),
        ]);

        $this->recordAudit($request, $identity, $organizationId, 'organization.status_toggled', $organization, [
            'before' => ['status' => $organization->status],
            'after' => ['status' => $status],
        ]);
        if ($status === 'inactive') {
            $this->forgetInactiveOrganizationSelection($request, $organizationId);
        }

        return redirect()->route('syazna.organizations.index')
            ->with('status', __('Organization status updated.'));
    }

    public function storeSubsidiary(Request $request, string $organizationId): RedirectResponse
    {
        $identity = $this->globalAdministratorIdentity($request);
        $core = DB::connection('core');
        $organization = $core->table('organizations')->where('id', $organizationId)->firstOrFail();
        $validated = $request->validate($this->subsidiaryRules($organizationId));
        $name = trim($validated['sub_name']);
        $slug = filled($validated['sub_slug'] ?? null)
            ? trim($validated['sub_slug'])
            : Str::slug($name);

        if ($name === '') {
            throw ValidationException::withMessages(['sub_name' => __('Enter a subsidiary name.')]);
        }
        if ($slug === '') {
            throw ValidationException::withMessages(['sub_slug' => __('Enter a name that can be used to create a subsidiary slug.')]);
        }

        $subOrganizationId = (string) Str::ulid();
        $now = now();
        $subsidiary = [
            'id' => $subOrganizationId,
            'organization_id' => $organizationId,
            'name' => $name,
            'slug' => $slug,
            'industry' => filled($validated['sub_industry'] ?? null) ? trim($validated['sub_industry']) : null,
            'status' => $validated['sub_status'],
            'plan' => $organization->plan,
            'default_locale' => $organization->default_locale,
            'require_2fa_for_admin_hr' => $validated['sub_require_2fa_for_admin_hr'],
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $stateCodes = $validated['sub_state_codes'] ?? [];

        $core->transaction(function () use ($core, $subsidiary, $subOrganizationId, $stateCodes): void {
            app(LetterEntityCodeResolver::class)->allocateForSubOrganization($subOrganizationId, $subsidiary['slug']);
            $core->table('sub_organizations')->insert($subsidiary);
            $this->syncStateCodes($core, 'sub_organization_states', 'sub_organization_id', $subOrganizationId, $stateCodes);
        });

        $this->recordAudit($request, $identity, $organizationId, 'suborganization.created', $subsidiary, [
            'after' => $subsidiary + ['state_codes' => $stateCodes],
        ]);

        return redirect()->route('syazna.organizations.index')
            ->with('status', __('Subsidiary created.'));
    }

    public function updateSubsidiary(Request $request, string $organizationId, string $subsidiaryId): RedirectResponse
    {
        $identity = $this->globalAdministratorIdentity($request);
        $core = DB::connection('core');
        $organization = $core->table('organizations')->where('id', $organizationId)->firstOrFail();
        $subsidiary = $core->table('sub_organizations')
            ->where('organization_id', $organizationId)
            ->where('id', $subsidiaryId)
            ->firstOrFail();
        $validated = $request->validate($this->subsidiaryRules($organizationId, $subsidiaryId));
        $name = trim($validated['sub_name']);
        $slug = filled($validated['sub_slug'] ?? null)
            ? trim($validated['sub_slug'])
            : Str::slug($name);
        if ($name === '') {
            throw ValidationException::withMessages(['sub_name' => __('Enter a subsidiary name.')]);
        }
        if ($slug === '') {
            throw ValidationException::withMessages(['sub_slug' => __('Enter a name that can be used to create a subsidiary slug.')]);
        }
        if ($core->table('sub_organizations')
            ->where('organization_id', $organizationId)
            ->where('slug', $slug)
            ->where('id', '!=', $subsidiaryId)
            ->exists()) {
            throw ValidationException::withMessages(['sub_slug' => __('A subsidiary with this slug already exists in this organization.')]);
        }

        $stateCodes = $validated['sub_state_codes'] ?? [];
        $before = (array) $subsidiary;
        $before['state_codes'] = $core->table('sub_organization_states')
            ->where('sub_organization_id', $subsidiaryId)
            ->pluck('state_code')
            ->all();
        $after = [
            'name' => $name,
            'slug' => $slug,
            'industry' => filled($validated['sub_industry'] ?? null) ? trim($validated['sub_industry']) : null,
            'status' => $validated['sub_status'],
            'plan' => $organization->plan,
            'default_locale' => $organization->default_locale,
            'require_2fa_for_admin_hr' => $validated['sub_require_2fa_for_admin_hr'],
            'updated_at' => now(),
        ];

        $core->transaction(function () use ($core, $subsidiaryId, $after, $stateCodes): void {
            app(LetterEntityCodeResolver::class)->allocateForSubOrganization($subsidiaryId, $after['slug']);
            $core->table('sub_organizations')->where('id', $subsidiaryId)->update($after);
            $this->syncStateCodes($core, 'sub_organization_states', 'sub_organization_id', $subsidiaryId, $stateCodes);
        });

        $this->recordAudit($request, $identity, $organizationId, 'suborganization.updated', [
            'id' => $subsidiaryId,
            'organization_id' => $organizationId,
            ...$after,
        ], ['before' => $before, 'after' => $after + ['state_codes' => $stateCodes]]);

        return redirect()->route('syazna.organizations.index')
            ->with('status', __('Subsidiary details updated.'));
    }

    public function toggleSubsidiaryStatus(Request $request, string $organizationId, string $subsidiaryId): RedirectResponse
    {
        $identity = $this->globalAdministratorIdentity($request);
        $core = DB::connection('core');
        $subsidiary = $core->table('sub_organizations')
            ->where('organization_id', $organizationId)
            ->where('id', $subsidiaryId)
            ->firstOrFail();
        $status = $subsidiary->status === 'active' ? 'inactive' : 'active';
        $core->table('sub_organizations')->where('id', $subsidiaryId)->update([
            'status' => $status,
            'updated_at' => now(),
        ]);

        $this->recordAudit($request, $identity, $organizationId, 'suborganization.status_toggled', $subsidiary, [
            'before' => ['status' => $subsidiary->status],
            'after' => ['status' => $status],
        ]);

        return redirect()->route('syazna.organizations.index')
            ->with('status', __('Subsidiary status updated.'));
    }

    private function organizationRules(?string $organizationId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:100',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('core.organizations', 'slug')->ignore($organizationId),
            ],
            'industry' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'state_codes' => ['required', 'array', 'min:1'],
            'state_codes.*' => ['required', 'string', 'distinct', Rule::exists('core.states', 'code')],
            'plan' => ['required', Rule::in(['outsourcing', 'standalone'])],
            'require_2fa_for_admin_hr' => ['required', 'boolean'],
        ];
    }

    private function subsidiaryRules(string $organizationId, ?string $subsidiaryId = null): array
    {
        return [
            'sub_name' => ['required', 'string', 'max:255'],
            'sub_slug' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('core.sub_organizations', 'slug')
                    ->where('organization_id', $organizationId)
                    ->ignore($subsidiaryId),
            ],
            'sub_industry' => ['nullable', 'string', 'max:255'],
            'sub_status' => ['required', Rule::in(['active', 'inactive'])],
            'sub_state_codes' => ['nullable', 'array'],
            'sub_state_codes.*' => ['required', 'string', 'distinct', Rule::exists('core.states', 'code')],
            'sub_require_2fa_for_admin_hr' => ['required', 'boolean'],
        ];
    }

    private function syncStateCodes($core, string $table, string $foreignKey, string $id, array $stateCodes): void
    {
        $core->table($table)->where($foreignKey, $id)->delete();
        if ($stateCodes === []) {
            return;
        }

        $now = now();
        $core->table($table)->insert(array_map(
            fn (string $code): array => [
                $foreignKey => $id,
                'state_code' => $code,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $stateCodes,
        ));
    }

    private function globalAdministratorIdentity(Request $request): array
    {
        $identity = $request->attributes->get('letter.identity');
        abort_unless(app(LetterPermissions::class)->isGlobalAdministrator($identity), 403);

        return $identity;
    }

    private function forgetInactiveOrganizationSelection(Request $request, string $organizationId): void
    {
        if ($request->session()->get('letter.organization_id') === $organizationId) {
            $request->session()->forget('letter.organization_id');
        }
    }

    private function recordAudit(
        Request $request,
        array $identity,
        string $organizationId,
        string $action,
        object|array $subject,
        array $changes,
    ): void {
        $subjectId = \is_array($subject) ? ($subject['id'] ?? null) : ($subject->id ?? null);
        AuditLog::query()->create([
            'organization_id' => $organizationId,
            'actor_user_id' => $identity['user']['id'],
            'action' => $action,
            'subject_type' => str_starts_with($action, 'suborganization.') ? 'sub_organization' : 'organization',
            'subject_id' => $subjectId,
            'changes' => $changes,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
