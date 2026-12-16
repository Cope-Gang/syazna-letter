<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\CoreMembershipLetterPersonCode;
use App\Support\LetterPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MemberManagementController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $this->authorizeMemberManagement($identity);
        $core = DB::connection('core');
        $organizationId = $identity['organization']['id'];

        $validated = $request->validate($this->memberRules($request, $identity, null, true));

        $user = $core->table('users')
            ->whereRaw('LOWER(email) = ?', [strtolower($validated['email'])])
            ->first(['id', 'name', 'status']);
        abort_if($user === null, 404);
        abort_if($user->status !== 'active', 409);

        $membershipId = (string) Str::ulid();
        $membershipData = $this->membershipData($validated);
        $now = now();
        $core->transaction(function () use ($core, $membershipId, $organizationId, $user, $membershipData, $validated, $now): void {
            $core->table('memberships')->insert([
                'id' => $membershipId,
                'organization_id' => $organizationId,
                'user_id' => $user->id,
            ] + $membershipData + [
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($user->name !== $validated['name']) {
                $core->table('users')
                    ->where('id', $user->id)
                    ->update(['name' => $validated['name'], 'updated_at' => $now]);
            }

            if (($membershipData['status'] ?? 'active') === 'active') {
                app(CoreMembershipLetterPersonCode::class)->ensureForMembership($organizationId, $membershipId);
            }
        });

        if ($user->name !== $validated['name']) {
            $this->recordChange('user.updated', $identity, $user->id, [
                'before' => ['name' => $user->name],
                'after' => ['name' => $validated['name']],
            ], $request, 'user');
        }

        $this->recordChange('membership.created', $identity, $membershipId, [
            'after' => $this->membershipAuditData($validated),
        ], $request);

        return redirect()->route('admin.members')->with('status', __('User added to organization.'));
    }

    public function update(Request $request, string $membership): RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');
        $this->authorizeMemberManagement($identity);
        $organizationId = $identity['organization']['id'];
        $core = DB::connection('core');
        $existing = $core->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.id', $membership)
            ->first([
                'memberships.id',
                'memberships.user_id',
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
                'users.name as user_name',
            ]);
        abort_if($existing === null, 404);
        if (! app(LetterPermissions::class)->isGlobalAdministrator($identity)
            && $identity['membership']['role'] === 'hr'
            && $existing->role === 'admin') {
            abort(403);
        }

        $validated = $request->validate($this->memberRules($request, $identity, $membership));

        $membershipData = $this->membershipData($validated);
        foreach (['address_line_1', 'address_line_2', 'address_line_3'] as $addressField) {
            if (! $request->exists($addressField)) {
                $membershipData[$addressField] = $existing->{$addressField};
            }
        }
        $now = now();
        $core->transaction(function () use ($core, $membership, $organizationId, $existing, $membershipData, $validated, $now): void {
            $core->table('memberships')
                ->where('organization_id', $organizationId)
                ->where('id', $membership)
                ->update($membershipData + ['updated_at' => $now]);

            if ($existing->user_name !== $validated['name']) {
                $core->table('users')
                    ->where('id', $existing->user_id)
                    ->update(['name' => $validated['name'], 'updated_at' => $now]);
            }

            if (($membershipData['status'] ?? $existing->status) === 'active') {
                app(CoreMembershipLetterPersonCode::class)->ensureForMembership($organizationId, $membership);
            }
        });

        if ($existing->user_name !== $validated['name']) {
            $this->recordChange('user.updated', $identity, $existing->user_id, [
                'before' => ['name' => $existing->user_name],
                'after' => ['name' => $validated['name']],
            ], $request, 'user');
        }

        $before = $this->existingMembershipAuditData($existing);
        $after = $this->membershipAuditData($validated);
        $changedPersonalFields = $this->changedPersonalFields($existing, $validated);
        if ($before !== $after || $changedPersonalFields !== []) {
            $this->recordChange('membership.updated', $identity, $membership, [
                'before' => $before,
                'after' => $after,
                'personal_fields_changed' => $changedPersonalFields,
            ], $request);
        }

        return redirect()->route('admin.members')->with('status', __('Member information updated.'));
    }

    /**
     * @param  array<string, mixed>  $identity
     * @return array<string, array<int, mixed>>
     */
    private function memberRules(Request $request, array $identity, ?string $membershipId, bool $creating = false): array
    {
        $core = DB::connection('core');
        $organizationId = $identity['organization']['id'];
        $emailRules = ['sometimes', 'prohibited'];

        if ($creating) {
            $emailRules = [
                'bail',
                'required',
                'email',
                'max:255',
                function (string $_attribute, mixed $value, \Closure $fail) use ($core, $organizationId): void {
                    $user = $core->table('users')
                        ->whereRaw('LOWER(email) = ?', [strtolower((string) $value)])
                        ->first(['id', 'status']);

                    if ($user === null) {
                        $fail(__('No Syazna account was found for this email.'));

                        return;
                    }

                    if ($user->status !== 'active') {
                        $fail(__('This Syazna account is inactive and cannot be added.'));

                        return;
                    }

                    if ($core->table('memberships')
                        ->where('organization_id', $organizationId)
                        ->where('user_id', $user->id)
                        ->exists()) {
                        $fail(__('This user is already a member of this organization.'));
                    }
                },
            ];
        }

        return [
            'email' => $emailRules,
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'in:'.implode(',', $this->assignableRoles($identity))],
            'status' => ['required', 'in:active,inactive'],
            'employee_no' => ['nullable', 'string', 'max:50'],
            'job_title' => ['sometimes', 'prohibited'],
            'job_title_id' => [
                'nullable',
                'string',
                function (string $_attribute, mixed $value, \Closure $fail) use ($core, $organizationId, $request): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $title = $core->table('job_titles')
                        ->where('organization_id', $organizationId)
                        ->where('id', $value)
                        ->first(['sub_organization_id']);

                    if ($title === null
                        || ($title->sub_organization_id !== null
                            && $title->sub_organization_id !== $request->input('sub_organization_id'))) {
                        $fail('The selected job title does not belong to this organization and subsidiary.');
                    }
                },
            ],
            'sub_organization_id' => [
                'nullable',
                'string',
                function (string $_attribute, mixed $value, \Closure $fail) use ($core, $organizationId): void {
                    if ($value !== null && $value !== ''
                        && ! $core->table('sub_organizations')
                            ->where('organization_id', $organizationId)
                            ->where('id', $value)
                            ->exists()) {
                        $fail('The selected subsidiary does not belong to this organization.');
                    }
                },
            ],
            'department_id' => [
                'nullable',
                'string',
                function (string $_attribute, mixed $value, \Closure $fail) use ($core, $organizationId, $request): void {
                    if ($value !== null && $value !== ''
                        && ! $core->table('departments')
                            ->where('organization_id', $organizationId)
                            ->where('sub_organization_id', $request->input('sub_organization_id') ?: null)
                            ->where('id', $value)
                            ->exists()) {
                        $fail('The selected department does not match this organization and subsidiary.');
                    }
                },
            ],
            'join_date' => ['required', 'date'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:join_date'],
            'supervisor_membership_id' => [
                'nullable',
                'string',
                function (string $_attribute, mixed $value, \Closure $fail) use ($core, $organizationId, $membershipId): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $query = $core->table('memberships')
                        ->where('organization_id', $organizationId)
                        ->where('id', $value);
                    if ($membershipId !== null) {
                        $query->where('id', '!=', $membershipId);
                    }
                    if (! $query->exists()) {
                        $fail('The selected supervisor must be another member of this organization.');
                    }
                },
            ],
            'manager_membership_id' => [
                'nullable',
                'string',
                function (string $_attribute, mixed $value, \Closure $fail) use ($core, $organizationId, $membershipId): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $query = $core->table('memberships')
                        ->where('organization_id', $organizationId)
                        ->where('id', $value);
                    if ($membershipId !== null) {
                        $query->where('id', '!=', $membershipId);
                    }
                    if (! $query->exists()) {
                        $fail('The selected manager must be another member of this organization.');
                    }
                },
            ],
            'is_executive' => ['nullable', 'boolean'],
            'gender' => ['nullable', 'in:male,female'],
            'marital_status' => ['nullable', 'in:single,married,divorced,widowed'],
            'identification_type' => ['nullable', 'required_with:identification_number', 'in:ic,passport'],
            'identification_number' => ['nullable', 'required_with:identification_type', 'string', 'max:100'],
            'address_line_1' => ['nullable', 'required_with:address_line_2,address_line_3', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'address_line_3' => ['nullable', 'string', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function membershipData(array $validated): array
    {
        return [
            'role' => $validated['role'],
            'status' => $validated['status'],
            'employee_no' => $validated['employee_no'] ?? null,
            'job_title' => $this->jobTitleName($validated),
            'job_title_id' => $validated['job_title_id'] ?? null,
            'sub_organization_id' => $validated['sub_organization_id'] ?? null,
            'department_id' => $validated['department_id'] ?? null,
            'join_date' => $validated['join_date'],
            'probation_end_date' => $validated['probation_end_date'] ?? null,
            'supervisor_membership_id' => $validated['supervisor_membership_id'] ?? null,
            'manager_membership_id' => $validated['manager_membership_id'] ?? null,
            'is_executive' => (bool) ($validated['is_executive'] ?? false),
            'gender' => $validated['gender'] ?? null,
            'marital_status' => $validated['marital_status'] ?? null,
            'identification_type' => $validated['identification_type'] ?? null,
            'identification_number' => $validated['identification_number'] ?? null,
            'address_line_1' => $validated['address_line_1'] ?? null,
            'address_line_2' => $validated['address_line_2'] ?? null,
            'address_line_3' => $validated['address_line_3'] ?? null,
            'phone_number' => $validated['phone_number'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $identity
     */
    private function authorizeMemberManagement(array $identity): void
    {
        abort_unless(
            app(LetterPermissions::class)->isGlobalAdministrator($identity)
                || \in_array($identity['membership']['role'] ?? null, ['admin', 'hr'], true),
            403,
        );
    }

    /**
     * @param  array<string, mixed>  $identity
     * @return list<string>
     */
    private function assignableRoles(array $identity): array
    {
        return ! app(LetterPermissions::class)->isGlobalAdministrator($identity)
            && ($identity['membership']['role'] ?? null) === 'hr'
            ? ['hr', 'manager', 'supervisor', 'employee']
            : ['admin', 'hr', 'manager', 'supervisor', 'employee'];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function membershipAuditData(array $validated): array
    {
        $auditFields = [
            'role',
            'status',
            'employee_no',
            'job_title',
            'sub_organization_id',
            'department_id',
            'join_date',
            'probation_end_date',
            'supervisor_membership_id',
            'manager_membership_id',
            'is_executive',
        ];

        return array_intersect_key($validated, array_flip($auditFields));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function changedPersonalFields(object $existing, array $validated): array
    {
        $personalFields = [
            'gender',
            'marital_status',
            'identification_type',
            'identification_number',
            'address_line_1',
            'address_line_2',
            'address_line_3',
            'phone_number',
        ];

        return array_values(array_filter(
            $personalFields,
            fn (string $field): bool => array_key_exists($field, $validated)
                && ($existing->{$field} ?? null) !== ($validated[$field] ?? null)
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function existingMembershipAuditData(object $existing): array
    {
        $auditFields = [
            'role',
            'status',
            'employee_no',
            'job_title',
            'sub_organization_id',
            'department_id',
            'join_date',
            'probation_end_date',
            'supervisor_membership_id',
            'manager_membership_id',
            'is_executive',
        ];
        $data = [];
        foreach ($auditFields as $field) {
            $data[$field] = $field === 'is_executive'
                ? (bool) $existing->{$field}
                : $existing->{$field};
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function jobTitleName(array $validated): ?string
    {
        if (empty($validated['job_title_id'])) {
            return null;
        }

        return DB::connection('core')->table('job_titles')
            ->where('id', $validated['job_title_id'])
            ->value('name');
    }

    /**
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $changes
     */
    private function recordChange(
        string $action,
        array $identity,
        string $subjectId,
        array $changes,
        Request $request,
        string $subjectType = 'membership',
    ): void {
        AuditLog::query()->create([
            'organization_id' => $identity['organization']['id'],
            'actor_user_id' => $identity['user']['id'],
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'changes' => $changes,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
