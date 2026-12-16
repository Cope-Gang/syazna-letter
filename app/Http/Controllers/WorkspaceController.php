<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LetterTemplate;
use App\Support\LetterPermissions;
use App\Support\LetterTypeCatalog;
use App\Support\SubOrganizationCatalog;
use App\Support\SystemMaintenanceMode;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request, SystemMaintenanceMode $maintenanceMode): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $templates = LetterTemplate::query()->where('organization_id', $organizationId);
        $canViewGeneratedLetters = $request->user()->can('letter.generated-letters.view');
        $activeMembers = DB::connection('core')->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->count();
        $generatedLetterCount = $canViewGeneratedLetters
            ? DB::connection('letter')->table('generated_letters')
                ->where('organization_id', $organizationId)
                ->count()
            : null;
        $activeLetterTypeCount = app(LetterTypeCatalog::class)->types($organizationId)->count();
        $recentLetters = DB::connection('letter')->table('generated_letters')
            ->join('letter_templates', function ($join): void {
                $join->on('letter_templates.id', '=', 'generated_letters.template_id')
                    ->on('letter_templates.organization_id', '=', 'generated_letters.organization_id');
            })
            ->where('generated_letters.organization_id', $organizationId)
            ->when(! $canViewGeneratedLetters, function ($query) use ($identity): void {
                $query->where('generated_letters.created_by_user_id', $identity['user']['id']);
            })
            ->orderByDesc('generated_letters.generated_at')
            ->limit(5)
            ->get([
                'generated_letters.id',
                'generated_letters.recipient_name_snapshot',
                'generated_letters.output_format',
                'generated_letters.rendered_document_path',
                'generated_letters.generated_at',
                'letter_templates.title as template_title',
            ]);

        return view('letter.home', [
            'identity' => $identity,
            'templateCount' => (clone $templates)->count(),
            'activeLetterTypeCount' => $activeLetterTypeCount,
            'draftCount' => (clone $templates)->where('status', 'draft')->count(),
            'publishedCount' => (clone $templates)->where('status', 'published')->count(),
            'activeMemberCount' => $activeMembers,
            'generatedLetterCount' => $generatedLetterCount,
            'canViewTemplates' => $request->user()->can('viewAny', LetterTemplate::class),
            'canViewGeneratedLetters' => $canViewGeneratedLetters,
            'recentLetters' => $recentLetters,
            'maintenanceModeEnabled' => $maintenanceMode->isEnabled($organizationId),
        ]);
    }

    public function members(Request $request): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $core = DB::connection('core');
        $subOrganizations = $core->table('sub_organizations')
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get(['id', 'name', 'status']);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:admin,hr,manager,supervisor,employee'],
            'status' => ['nullable', 'in:active,inactive'],
            'placement' => [
                'nullable',
                'string',
                Rule::in(array_merge(['organization'], $subOrganizations->pluck('id')->all())),
            ],
        ]);
        $memberQuery = $core->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->leftJoin('sub_organizations', function ($join): void {
                $join->on('sub_organizations.id', '=', 'memberships.sub_organization_id')
                    ->on('sub_organizations.organization_id', '=', 'memberships.organization_id');
            })
            ->where('memberships.organization_id', $organizationId)
            ->select([
                'memberships.id',
                'memberships.role',
                'memberships.status as membership_status',
                'sub_organizations.name as sub_organization_name',
                'users.name',
                'users.email',
                'users.status as user_status',
            ]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $memberQuery->where(function ($query) use ($search): void {
                $query->where('users.name', 'like', '%'.$search.'%')
                    ->orWhere('users.email', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['role'])) {
            $memberQuery->where('memberships.role', $filters['role']);
        }

        if (! empty($filters['status'])) {
            $memberQuery->where('memberships.status', $filters['status']);
        }

        if (($filters['placement'] ?? null) === 'organization') {
            $memberQuery->whereNull('memberships.sub_organization_id');
        } elseif (! empty($filters['placement'])) {
            $memberQuery->where('memberships.sub_organization_id', $filters['placement']);
        }

        $members = $memberQuery->orderBy('users.name')->paginate(15)->withQueryString();
        $isGlobalAdministrator = app(LetterPermissions::class)->isGlobalAdministrator($identity);
        $canManageMembers = $isGlobalAdministrator
            || \in_array($identity['membership']['role'] ?? null, ['admin', 'hr'], true);
        $editingMember = null;
        $requestedDrawer = $request->query('drawer');
        if (\in_array($requestedDrawer, ['add', 'edit'], true)) {
            abort_unless($canManageMembers, 403);
        }
        $addingMember = $requestedDrawer === 'add';
        if ($requestedDrawer === 'edit') {
            $editingMember = $core->table('memberships')
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('memberships.organization_id', $identity['organization']['id'])
                ->where('memberships.id', $request->query('membership'))
                ->first([
                    'memberships.id',
                    'memberships.role',
                    'memberships.status',
                    'memberships.employee_no',
                    'memberships.job_title',
                    'memberships.job_title_id',
                    'memberships.sub_organization_id',
                    'memberships.department_id',
                    'memberships.join_date',
                    'memberships.probation_end_date',
                    'memberships.supervisor_membership_id',
                    'memberships.manager_membership_id',
                    'memberships.is_executive',
                    'memberships.gender',
                    'memberships.marital_status',
                    'memberships.identification_type',
                    'memberships.identification_number',
                    'memberships.home_address',
                    'memberships.address_line_1',
                    'memberships.address_line_2',
                    'memberships.address_line_3',
                    'memberships.letter_person_code',
                    'memberships.phone_number',
                    'users.name',
                    'users.email',
                ]);
            abort_if($editingMember === null, 404);
            abort_if(
                ! $isGlobalAdministrator
                    && ($identity['membership']['role'] ?? null) === 'hr'
                    && $editingMember->role === 'admin',
                403,
            );
        }
        $drawerOpen = \in_array($requestedDrawer, ['add', 'edit'], true);
        $roleOptions = ! $isGlobalAdministrator
            && ($identity['membership']['role'] ?? null) === 'hr'
            ? ['hr' => 'HR', 'manager' => 'Manager', 'supervisor' => 'Supervisor', 'employee' => 'Employee']
            : ['admin' => 'Administrator', 'hr' => 'HR', 'manager' => 'Manager', 'supervisor' => 'Supervisor', 'employee' => 'Employee'];
        $departments = $core->table('departments')
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get(['id', 'name', 'sub_organization_id']);
        $jobTitles = $core->table('job_titles')
            ->leftJoin('sub_organizations', 'sub_organizations.id', '=', 'job_titles.sub_organization_id')
            ->where('job_titles.organization_id', $organizationId)
            ->orderBy('job_titles.name')
            ->get([
                'job_titles.id',
                'job_titles.name',
                'job_titles.sub_organization_id',
                'sub_organizations.name as sub_organization_name',
            ]);
        $reportingMembers = $core->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $organizationId)
            ->when($editingMember, fn ($query) => $query->where('memberships.id', '!=', $editingMember->id))
            ->orderBy('users.name')
            ->get([
                'memberships.id',
                'memberships.role',
                'memberships.status',
                'users.name',
            ]);

        return view('letter.administration.members', compact(
            'identity',
            'members',
            'filters',
            'canManageMembers',
            'addingMember',
            'editingMember',
            'drawerOpen',
            'roleOptions',
            'subOrganizations',
            'departments',
            'jobTitles',
            'reportingMembers',
        ));
    }

    public function activity(Request $request): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $subOrganizations = app(SubOrganizationCatalog::class)->forOrganization($organizationId);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'scope' => [
                'nullable',
                'string',
                Rule::in(app(SubOrganizationCatalog::class)->selectionValues($subOrganizations)),
            ],
        ]);
        $activityQuery = AuditLog::query()->where('organization_id', $organizationId);

        if (($filters['scope'] ?? null) === 'organization') {
            $activityQuery->whereNull('sub_organization_id');
        } elseif (! empty($filters['scope'])) {
            $activityQuery->where('sub_organization_id', $filters['scope']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $activityQuery->where(function ($query) use ($search): void {
                $query->where('action', 'like', '%'.$search.'%')
                    ->orWhere('subject_type', 'like', '%'.$search.'%')
                    ->orWhere('subject_id', 'like', '%'.$search.'%')
                    ->orWhere('changes', 'like', '%'.$search.'%');
            });
        }

        $activity = $activityQuery->orderByDesc('created_at')->paginate(15)->withQueryString();
        $subOrganizationsById = $subOrganizations->keyBy('id');
        $activity->getCollection()->transform(function (AuditLog $event) use ($subOrganizationsById): AuditLog {
            $subOrganization = $subOrganizationsById->get($event->getAttribute('sub_organization_id'));
            $event->setAttribute('scope_name', $event->getAttribute('sub_organization_id') === null
                ? __('Organization-wide')
                : ($subOrganization->name ?? __('Unavailable')));

            return $event;
        });
        $this->enrichActivity($activity, $organizationId);

        return view('letter.administration.activity', compact('identity', 'activity', 'filters', 'subOrganizations'));
    }

    private function enrichActivity(LengthAwarePaginator $activity, string $organizationId): void
    {
        $events = $activity->getCollection();
        if ($events->isEmpty()) {
            return;
        }

        $letter = DB::connection('letter');
        $core = DB::connection('core');
        $subjectTypeFor = fn (AuditLog $event): ?string => $event->getAttribute('subject_type') === null
            ? null
            : (string) $event->getAttribute('subject_type');
        $subjectIdFor = fn (AuditLog $event): ?string => $event->getAttribute('subject_id') === null
            ? null
            : (string) $event->getAttribute('subject_id');
        $generatedIds = $events
            ->filter(fn (AuditLog $event): bool => $subjectTypeFor($event) === 'generated_letter')
            ->pluck('subject_id')
            ->filter()
            ->unique()
            ->values();
        $generatedRecords = collect();
        if ($generatedIds->isNotEmpty()) {
            $generatedRecords = $letter->table('generated_letters as generated')
                ->leftJoin('letter_templates as templates', function (JoinClause $join): void {
                    $join->on('templates.id', '=', 'generated.template_id')
                        ->on('templates.organization_id', '=', 'generated.organization_id');
                })
                ->leftJoin('letter_template_versions as versions', function (JoinClause $join): void {
                    $join->on('versions.id', '=', 'generated.template_version_id')
                        ->on('versions.organization_id', '=', 'generated.organization_id')
                        ->on('versions.template_id', '=', 'generated.template_id');
                })
                ->where('generated.organization_id', $organizationId)
                ->whereIn('generated.id', $generatedIds)
                ->get([
                    'generated.id',
                    'generated.template_id',
                    'generated.template_version_id',
                    'generated.recipient_membership_id',
                    'generated.recipient_name_snapshot',
                    'generated.output_format',
                    'templates.title as template_title',
                    'versions.version_no as template_version_no',
                ])
                ->keyBy('id');
        }

        $changesFor = fn (AuditLog $event): array => \is_array($event->changes) ? $event->changes : [];
        $templateIds = $events->flatMap(function (AuditLog $event) use (
            $changesFor,
            $generatedRecords,
            $subjectIdFor,
            $subjectTypeFor,
        ): array {
            $changes = $changesFor($event);
            $templateId = $changes['template_id'] ?? null;
            $subjectId = $subjectIdFor($event);
            $generated = $generatedRecords->get($subjectId);
            if ($subjectTypeFor($event) === LetterTemplate::class) {
                $templateId = $subjectId;
            } elseif ($templateId === null && $generated !== null) {
                $templateId = $generated->template_id;
            }

            return \is_string($templateId) ? [$templateId] : [];
        })->unique()->values();
        $templateInfo = $templateIds->isEmpty()
            ? collect()
            : $letter->table('letter_templates')
                ->leftJoin('letter_types', function ($join): void {
                    $join->on('letter_types.id', '=', 'letter_templates.letter_type_id')
                        ->on('letter_types.organization_id', '=', 'letter_templates.organization_id');
                })
                ->where('letter_templates.organization_id', $organizationId)
                ->whereIn('letter_templates.id', $templateIds)
                ->get([
                    'letter_templates.id',
                    'letter_templates.title',
                    'letter_types.name as letter_type_name',
                ])
                ->keyBy('id');

        $membershipIds = $events->flatMap(function (AuditLog $event) use (
            $changesFor,
            $generatedRecords,
            $subjectIdFor,
            $subjectTypeFor,
        ): array {
            $subjectId = $subjectIdFor($event);
            $ids = $subjectTypeFor($event) === 'membership' && $subjectId !== null
                ? [$subjectId]
                : [];
            $changes = $changesFor($event);
            $recipientMembershipId = $changes['recipient_membership_id'] ?? null;
            $generated = $generatedRecords->get($subjectId);
            $recipientMembershipId ??= $generated->recipient_membership_id ?? null;
            if (\is_string($recipientMembershipId)) {
                $ids[] = $recipientMembershipId;
            }

            return $ids;
        })->unique()->values();
        $members = $membershipIds->isEmpty()
            ? collect()
            : $core->table('memberships')
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('memberships.organization_id', $organizationId)
                ->whereIn('memberships.id', $membershipIds)
                ->get([
                    'memberships.id as membership_id',
                    'memberships.user_id',
                    'users.name',
                ])
                ->keyBy('membership_id');

        $userIds = $events->pluck('actor_user_id')
            ->merge($events->filter(fn (AuditLog $event): bool => $subjectTypeFor($event) === 'user')->pluck('subject_id'))
            ->merge($members->pluck('user_id'))
            ->filter(fn (mixed $id): bool => \is_string($id) && $id !== '')
            ->unique()
            ->values();
        $users = $userIds->isEmpty()
            ? collect()
            : $core->table('users')
                ->whereIn('id', $userIds)
                ->get(['id', 'name', 'email'])
                ->keyBy('id');

        foreach ($events as $event) {
            $changes = $changesFor($event);
            $subjectType = $subjectTypeFor($event);
            $subjectId = $subjectIdFor($event);
            $actorUserId = $event->getAttribute('actor_user_id');
            $generated = $generatedRecords->get($subjectId);
            $templateId = $changes['template_id'] ?? null;
            if ($subjectType === LetterTemplate::class) {
                $templateId = $subjectId;
            } elseif ($templateId === null && $generated !== null) {
                $templateId = $generated->template_id;
            }
            $template = $templateId === null ? null : $templateInfo->get($templateId);
            $event->template_title = $changes['template_title']
                ?? $template?->title
                ?? $generated->template_title
                ?? null;
            $event->letter_type_name = $changes['letter_type_name'] ?? $template?->letter_type_name;
            $event->template_version_no = $changes['version_no']
                ?? $generated->template_version_no
                ?? null;
            $recipientMembershipId = $changes['recipient_membership_id']
                ?? $generated->recipient_membership_id
                ?? null;
            $recipient = $recipientMembershipId === null ? null : $members->get($recipientMembershipId);
            $event->recipient_name = $changes['recipient_name']
                ?? $generated->recipient_name_snapshot
                ?? $recipient?->name
                ?? null;
            $event->actor_name = $users->get($actorUserId)?->name;
            $event->actor_email = $users->get($actorUserId)?->email;
            $event->subject_name = match ($subjectType) {
                'membership' => $changes['member_name'] ?? $members->get($subjectId)?->name,
                'user' => $users->get($subjectId)?->name,
                'department', 'organization', 'sub_organization' => $changes['after']['name']
                    ?? $changes['before']['name']
                    ?? null,
                LetterTemplate::class => $event->template_title,
                default => null,
            };
            $event->subject_type_label = match ($subjectType) {
                LetterTemplate::class => __('Letter template'),
                'generated_letter' => __('Generated letter'),
                'membership' => __('Membership'),
                'user' => __('User account'),
                'department' => __('Department'),
                'organization' => __('Organization'),
                'sub_organization' => __('Subsidiary'),
                default => $subjectType === null
                    ? __('Workspace')
                    : __(class_basename($subjectType)),
            };
            $event->details = $changes;
            $event->generated_output_format = $generated->output_format ?? $changes['output_format'] ?? null;
        }
    }

    public function access(Request $request): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $core = DB::connection('core');
        $memberFilters = $request->validate([
            'member_search' => ['nullable', 'string', 'max:100'],
        ]);
        $roleCounts = $core->table('memberships')
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->select('role', DB::raw('COUNT(*) as member_count'))
            ->groupBy('role')
            ->pluck('member_count', 'role');
        $permissionMap = app(LetterPermissions::class);
        $roles = [
            ['key' => 'admin', 'label' => 'Administrator', 'role' => 'admin'],
            ['key' => 'hr', 'label' => 'HR', 'role' => 'hr'],
            ['key' => 'manager', 'label' => 'Manager', 'role' => 'manager'],
            ['key' => 'supervisor', 'label' => 'Supervisor', 'role' => 'supervisor'],
            ['key' => 'employee', 'label' => 'Employee', 'role' => 'employee'],
        ];
        $roleRows = array_map(function (array $role) use ($permissionMap, $roleCounts): array {
            $permissions = $permissionMap->forMembership($role['role'], false);

            return [
                ...$role,
                'member_count' => $roleCounts[$role['key']] ?? 0,
                'can_view_templates' => \in_array('letter.templates.view', $permissions, true),
                'can_manage_templates' => \in_array('letter.templates.manage', $permissions, true),
                'can_manage_members' => \in_array('letter.members.view', $permissions, true),
                'can_manage_departments' => \in_array('letter.departments.manage', $permissions, true),
                'can_view_activity' => \in_array('letter.activity.view', $permissions, true),
                'can_view_generated_letters' => \in_array('letter.generated-letters.view', $permissions, true),
            ];
        }, $roles);
        $permissionDefinitions = $permissionMap->overridablePermissions();
        $memberQuery = $core->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->where('users.is_super_admin', false)
            ->select([
                'memberships.id',
                'memberships.role',
                'memberships.employee_no',
                'users.name',
                'users.email',
            ])
            ->orderBy('users.name');
        if (! empty($memberFilters['member_search'])) {
            $search = $memberFilters['member_search'];
            $memberQuery->where(function ($query) use ($search): void {
                $query->where('users.name', 'like', '%'.$search.'%')
                    ->orWhere('users.email', 'like', '%'.$search.'%')
                    ->orWhere('memberships.employee_no', 'like', '%'.$search.'%')
                    ->orWhere('memberships.role', 'like', '%'.$search.'%');
            });
        }

        $members = $memberQuery->paginate(10, ['*'], 'members_page')->withQueryString();
        $memberOverrides = DB::connection('letter')->table('letter_member_permission_overrides')
            ->where('organization_id', $organizationId)
            ->whereIn('membership_id', $members->getCollection()->pluck('id'))
            ->whereIn('permission', array_keys($permissionDefinitions))
            ->get(['membership_id', 'permission', 'allowed'])
            ->groupBy('membership_id');
        $members->getCollection()->transform(function (object $member) use (
            $memberOverrides,
            $permissionMap,
        ): object {
            $member->role_permissions = $permissionMap->forMembership($member->role, false);
            $member->permission_overrides = [];

            foreach ($memberOverrides->get($member->id, []) as $override) {
                $member->permission_overrides[$override->permission] = (bool) $override->allowed;
            }

            return $member;
        });

        return view('letter.administration.access', [
            'identity' => $identity,
            'roleRows' => $roleRows,
            'members' => $members,
            'permissionDefinitions' => $permissionDefinitions,
            'memberFilters' => $memberFilters,
        ]);
    }

    public function updateMemberPermissions(Request $request, string $membership): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $member = DB::connection('core')->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.id', $membership)
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->where('users.is_super_admin', false)
            ->first([
                'memberships.id',
                'memberships.role',
                'users.name',
            ]);
        abort_if($member === null, 404);

        $permissionDefinitions = app(LetterPermissions::class)->overridablePermissions();
        $permissionKeys = array_keys($permissionDefinitions);
        $validated = $request->validate([
            'permissions' => ['required', 'array'],
        ]);
        $selections = $validated['permissions'];
        if (array_diff(array_keys($selections), $permissionKeys) !== []
            || array_diff($permissionKeys, array_keys($selections)) !== []) {
            throw ValidationException::withMessages([
                'permissions' => __('Select a valid value for every permission.'),
            ]);
        }
        foreach ($permissionKeys as $permission) {
            if (! \is_string($selections[$permission])
                || ! \in_array($selections[$permission], ['inherit', 'allow', 'deny'], true)) {
                throw ValidationException::withMessages([
                    'permissions' => __('Select a valid value for every permission.'),
                ]);
            }
        }

        $letter = DB::connection('letter');
        $before = $letter->table('letter_member_permission_overrides')
            ->where('organization_id', $organizationId)
            ->where('membership_id', $membership)
            ->whereIn('permission', $permissionKeys)
            ->get(['permission', 'allowed'])
            ->mapWithKeys(fn (object $override): array => [
                $override->permission => (bool) $override->allowed,
            ])
            ->all();
        $after = [];
        foreach ($permissionKeys as $permission) {
            if ($selections[$permission] !== 'inherit') {
                $after[$permission] = $selections[$permission] === 'allow';
            }
        }
        ksort($before);
        ksort($after);

        if ($before === $after) {
            return redirect()->route('admin.access')->with('status', __('No permission changes were made.'));
        }

        $now = now();
        $letter->transaction(function () use (
            $letter,
            $organizationId,
            $membership,
            $permissionKeys,
            $before,
            $after,
            $member,
            $identity,
            $request,
            $now,
        ): void {
            $letter->table('letter_member_permission_overrides')
                ->where('organization_id', $organizationId)
                ->where('membership_id', $membership)
                ->whereIn('permission', $permissionKeys)
                ->delete();

            if ($after !== []) {
                $letter->table('letter_member_permission_overrides')->insert(
                    array_map(
                        fn (string $permission, bool $allowed): array => [
                            'id' => (string) Str::ulid(),
                            'organization_id' => $organizationId,
                            'membership_id' => $membership,
                            'permission' => $permission,
                            'allowed' => $allowed,
                            'updated_by_user_id' => $identity['user']['id'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        array_keys($after),
                        array_values($after),
                    ),
                );
            }

            AuditLog::query()->create([
                'organization_id' => $organizationId,
                'actor_user_id' => $identity['user']['id'],
                'action' => 'member.permissions.updated',
                'subject_type' => 'membership',
                'subject_id' => $membership,
                'changes' => [
                    'member_name' => $member->name,
                    'role' => $member->role,
                    'permission_overrides' => [
                        'before' => $this->permissionOverrideLabels($permissionKeys, $before),
                        'after' => $this->permissionOverrideLabels($permissionKeys, $after),
                    ],
                ],
                'ip_address' => $request->ip(),
                'created_at' => $now,
            ]);
        });

        return redirect()->route('admin.access')->with('status', __('Member permissions updated.'));
    }

    /**
     * @param  list<string>  $permissionKeys
     * @param  array<string, bool>  $overrides
     * @return array<string, bool>
     */
    private function permissionOverrideLabels(array $permissionKeys, array $overrides): array
    {
        return array_intersect_key($overrides, array_flip($permissionKeys));
    }

    public function account(Request $request): View
    {
        return view('letter.account', [
            'identity' => $request->attributes->get('letter.identity'),
        ]);
    }

    public function help(Request $request): View
    {
        return view('letter.help', [
            'identity' => $request->attributes->get('letter.identity'),
        ]);
    }
}
