<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $core = DB::connection('core');
        $subOrganizations = $core->table('sub_organizations')
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get(['id', 'name', 'status']);
        $departmentOwners = $subOrganizations
            ->where('status', 'active')
            ->values();
        $scopeOptions = ['all', 'organization', ...$subOrganizations->pluck('id')->all()];
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'scope' => ['nullable', 'string', Rule::in($scopeOptions)],
        ]);
        $drawer = $request->query('drawer');
        $editingDepartment = null;
        if ($drawer === 'edit') {
            $editingDepartment = $core->table('departments')
                ->where('organization_id', $organizationId)
                ->where('id', $request->query('department'))
                ->first();
            abort_if($editingDepartment === null, 404);
        }
        $drawerOpen = \in_array($drawer, ['create', 'edit'], true);
        $scope = $filters['scope'] ?? 'all';
        $departmentQuery = $core->table('departments')
            ->leftJoin('sub_organizations', function ($join): void {
                $join->on('sub_organizations.id', '=', 'departments.sub_organization_id')
                    ->on('sub_organizations.organization_id', '=', 'departments.organization_id');
            })
            ->where('departments.organization_id', $organizationId)
            ->select([
                'departments.id',
                'departments.name',
                'departments.scope_id',
                'departments.sub_organization_id',
                'sub_organizations.name as sub_organization_name',
            ]);

        if ($scope === 'organization') {
            $departmentQuery->whereNull('departments.sub_organization_id');
        } elseif ($scope !== 'all') {
            $departmentQuery->where('departments.sub_organization_id', $scope);
        }

        if (! empty($filters['search'])) {
            $departmentQuery->where('departments.name', 'like', '%'.$filters['search'].'%');
        }

        $departments = $departmentQuery
            ->orderBy('departments.name')
            ->paginate(15)
            ->withQueryString();
        $departmentIds = $departments->getCollection()->pluck('id')->all();
        $memberCounts = $departmentIds === []
            ? collect()
            : $core->table('memberships')
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->whereIn('department_id', $departmentIds)
                ->select('department_id', DB::raw('COUNT(*) as active_members_count'))
                ->groupBy('department_id')
                ->pluck('active_members_count', 'department_id');

        $departments->getCollection()->transform(function (object $department) use ($memberCounts): object {
            $department->active_members_count = (int) ($memberCounts[$department->id] ?? 0);

            return $department;
        });

        return view('letter.administration.departments.index', compact(
            'identity',
            'departments',
            'filters',
            'scope',
            'subOrganizations',
            'departmentOwners',
            'editingDepartment',
            'drawerOpen',
        ));
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('admin.departments.index', ['drawer' => 'create']);
    }

    public function store(Request $request): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $validated = $this->validateDepartment($request, $organizationId);
        $subOrganizationId = $validated['sub_organization_id'] ?? null;

        $department = DB::connection('core')->transaction(function () use ($validated, $organizationId, $subOrganizationId): array {
            $this->assertNameAvailable($organizationId, $subOrganizationId, $validated['name']);
            $department = [
                'id' => (string) Str::ulid(),
                'organization_id' => $organizationId,
                'sub_organization_id' => $subOrganizationId,
                'scope_id' => $subOrganizationId ?: $organizationId,
                'name' => $validated['name'],
                'created_at' => now(),
                'updated_at' => now(),
            ];

            DB::connection('core')->table('departments')->insert($department);

            return $department;
        });

        $this->recordChange('department.created', $identity, $department['id'], [
            'after' => [
                'name' => $department['name'],
                'sub_organization_id' => $department['sub_organization_id'],
            ],
        ], $request);

        return redirect()->route('admin.departments.index')->with('status', __('Department created.'));
    }

    public function edit(Request $request, string $department): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $exists = DB::connection('core')->table('departments')
            ->where('organization_id', $identity['organization']['id'])
            ->where('id', $department)
            ->exists();
        abort_unless($exists, 404);

        return redirect()->route('admin.departments.index', [
            'drawer' => 'edit',
            'department' => $department,
        ]);
    }

    public function update(Request $request, string $department): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $validated = $this->validateDepartment($request, $organizationId);
        $subOrganizationId = $validated['sub_organization_id'] ?? null;

        $change = DB::connection('core')->transaction(function () use ($department, $organizationId, $subOrganizationId, $validated): array {
            $core = DB::connection('core');
            $existing = $core->table('departments')
                ->where('organization_id', $organizationId)
                ->where('id', $department)
                ->lockForUpdate()
                ->first();
            abort_if($existing === null, 404);

            if ($existing->sub_organization_id !== $subOrganizationId) {
                $incompatibleMemberships = $core->table('memberships')
                    ->where('organization_id', $organizationId)
                    ->where('department_id', $department)
                    ->when(
                        $subOrganizationId === null,
                        fn ($query) => $query->whereNotNull('sub_organization_id'),
                        fn ($query) => $query->where(function ($query) use ($subOrganizationId): void {
                            $query->whereNull('sub_organization_id')
                                ->orWhere('sub_organization_id', '!=', $subOrganizationId);
                        }),
                    )
                    ->exists();

                if ($incompatibleMemberships) {
                    throw ValidationException::withMessages([
                        'sub_organization_id' => __('Reassign members to the selected organization or subsidiary before changing this department owner.'),
                    ]);
                }
            }

            $this->assertNameAvailable($organizationId, $subOrganizationId, $validated['name'], $department);
            $before = [
                'name' => $existing->name,
                'sub_organization_id' => $existing->sub_organization_id,
            ];
            $after = [
                'name' => $validated['name'],
                'sub_organization_id' => $subOrganizationId,
            ];

            $core->table('departments')
                ->where('organization_id', $organizationId)
                ->where('id', $department)
                ->update([
                    'name' => $validated['name'],
                    'sub_organization_id' => $subOrganizationId,
                    'scope_id' => $subOrganizationId ?: $organizationId,
                    'updated_at' => now(),
                ]);

            return compact('before', 'after');
        });

        $this->recordChange('department.updated', $identity, $department, $change, $request);

        return redirect()->route('admin.departments.index')->with('status', __('Department updated.'));
    }

    /**
     * @return array{name: string, sub_organization_id: string|null}
     */
    private function validateDepartment(Request $request, string $organizationId): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sub_organization_id' => [
                'nullable',
                'string',
                Rule::exists('core.sub_organizations', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active'),
            ],
        ]);
        $validated['name'] = trim($validated['name']);

        if ($validated['name'] === '') {
            throw ValidationException::withMessages(['name' => __('Enter a department name.')]);
        }

        return [
            'name' => $validated['name'],
            'sub_organization_id' => $validated['sub_organization_id'] ?? null,
        ];
    }

    private function assertNameAvailable(
        string $organizationId,
        ?string $subOrganizationId,
        string $name,
        ?string $exceptId = null,
    ): void {
        $query = DB::connection('core')->table('departments')
            ->where('organization_id', $organizationId)
            ->where('scope_id', $subOrganizationId ?: $organizationId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => __('A department with this name already exists in the selected organization or subsidiary.'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $changes
     */
    private function recordChange(
        string $action,
        array $identity,
        string $departmentId,
        array $changes,
        Request $request,
    ): void {
        AuditLog::query()->create([
            'organization_id' => $identity['organization']['id'],
            'actor_user_id' => $identity['user']['id'],
            'action' => $action,
            'subject_type' => 'department',
            'subject_id' => $departmentId,
            'changes' => $changes,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
