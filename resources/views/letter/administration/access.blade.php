@extends('layouts.letter')

@section('title', __('Roles & permissions'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('ADMINISTRATION') }}</span>
        <h1>{{ __('Roles & permissions') }}</h1>
        <p>{{ __('Letter access follows each member’s role in the shared Syazna organization.') }}</p>
    </div>
    <div class="page-heading-actions">
        <a class="action-button" href="{{ route('admin.members') }}">{{ __('Manage organization members') }}</a>
        <button class="secondary-button" type="button" data-slide-over-open="role-assignment-help">{{ __('Role management info') }}</button>
    </div>
</section>

<section class="data-card">
    <div class="table-scroll">
        <table class="workspace-table permission-table">
            <thead>
                <tr>
                    <th>{{ __('Shared role') }}</th>
                    <th>{{ __('Active members') }}</th>
                    <th>{{ __('View templates') }}</th>
                    <th>{{ __('Manage templates') }}</th>
                    <th>{{ __('Member administration') }}</th>
                    <th>{{ __('Departments') }}</th>
                    <th>{{ __('Generated letters') }}</th>
                    <th>{{ __('Activity log') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($roleRows as $role)
                    <tr>
                        <td><strong>{{ $role['label'] }}</strong></td>
                        <td>
                            @if ($role['key'] !== 'super_admin')
                                <a class="text-action" href="{{ route('admin.members', ['role' => $role['key'], 'status' => 'active']) }}">{{ number_format($role['member_count']) }}</a>
                            @else
                                {{ number_format($role['member_count']) }}
                            @endif
                        </td>
                        <td>{{ __($role['can_view_templates'] ? 'Yes' : 'No') }}</td>
                        <td>{{ __($role['can_manage_templates'] ? 'Yes' : 'No') }}</td>
                        <td>{{ __($role['can_manage_members'] ? 'Yes' : 'No') }}</td>
                        <td>{{ __($role['can_manage_departments'] ? 'Yes' : 'No') }}</td>
                        <td>{{ __($role['can_view_generated_letters'] ? 'Yes' : 'No') }}</td>
                        <td>{{ __($role['can_view_activity'] ? 'Yes' : 'No') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="data-card-note">
        {{ __('Member counts reflect active memberships in this organization. Shared roles provide the defaults; overrides below apply only to Syazna Letter.') }}
        {{ __('Global super-administrators always retain all Letter permissions. Individual overrides cannot turn them off.') }}
    </p>
</section>

<section class="overview-section" aria-labelledby="member-permissions-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('MEMBER ACCESS') }}</span>
            <h2 id="member-permissions-title">{{ __('Individual member permissions') }}</h2>
            <p>{{ __('Use role defaults unless a member needs an explicit allow or deny for Syazna Letter.') }}</p>
        </div>
    </div>

    <form class="filter-panel member-permission-filter-panel" method="get" action="{{ route('admin.access') }}">
        <div class="filter-search">
            <label class="sr-only" for="member-permission-search">{{ __('Search members') }}</label>
            <input class="form-input" id="member-permission-search" name="member_search" value="{{ $memberFilters['member_search'] ?? '' }}" placeholder="{{ __('Search name, email, employee number, or role') }}">
        </div>
        <a class="secondary-button filter-reset" href="{{ route('admin.access') }}">{{ __('Reset filters') }}</a>
    </form>

    <section class="data-card member-permission-list">
        @if ($members->isEmpty())
            <div class="empty-state page-empty-state">
                <h2>{{ __('No active members found') }}</h2>
                <p>{{ __('Active organization members will appear here for individual permission settings.') }}</p>
            </div>
        @else
            <div class="data-card-toolbar">
                <span>{{ number_format($members->total()) }} {{ trans_choice('{1} member|[2,*] members', $members->total()) }}</span>
            </div>
            @foreach ($members as $member)
                @php
                    $oldPermissionValues = old('permissions', []);
                    $memberRole = __(str($member->role)->replace('_', ' ')->title()->toString());
                @endphp
                <details class="member-permission-item" @if ($errors->has('permissions') && old('permission_editor_membership') === $member->id) open @endif>
                    <summary>
                        <span class="member-permission-identity">
                            <strong>{{ $member->name }}</strong>
                            <small>{{ $member->email }} · {{ $memberRole }}@if ($member->employee_no) · {{ $member->employee_no }}@endif</small>
                        </span>
                        <span class="member-permission-summary">{{ trans_choice('{1} custom override|[2,*] custom overrides', count($member->permission_overrides)) }}</span>
                    </summary>
                    <form class="member-permission-form" method="post" action="{{ route('admin.access.member-permissions.update', $member->id) }}">
                        @csrf
                        @method('put')
                        <input type="hidden" name="permission_editor_membership" value="{{ $member->id }}">
                        @foreach ($permissionDefinitions as $permission => $permissionLabel)
                            @php
                                $hasOverride = array_key_exists($permission, $member->permission_overrides);
                                $selectedPermission = is_array($oldPermissionValues) && array_key_exists($permission, $oldPermissionValues)
                                    ? $oldPermissionValues[$permission]
                                    : ($hasOverride ? ($member->permission_overrides[$permission] ? 'allow' : 'deny') : 'inherit');
                                $roleAllowsPermission = in_array($permission, $member->role_permissions, true);
                            @endphp
                            <label class="permission-override-field">
                                <span>{{ __($permissionLabel) }}</span>
                                <small>{{ __('Role default: :value', ['value' => __($roleAllowsPermission ? 'Allowed' : 'Denied')]) }}</small>
                                <select class="form-input" name="permissions[{{ $permission }}]">
                                    <option value="inherit" @selected($selectedPermission === 'inherit')>{{ __('Use role default') }}</option>
                                    <option value="allow" @selected($selectedPermission === 'allow')>{{ __('Allow') }}</option>
                                    <option value="deny" @selected($selectedPermission === 'deny')>{{ __('Deny') }}</option>
                                </select>
                            </label>
                        @endforeach
                        @error('permissions') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                        <button class="action-button member-permission-submit" type="submit">{{ __('Save permissions') }}</button>
                    </form>
                </details>
            @endforeach
            <div class="table-pagination">{{ $members->links() }}</div>
        @endif
    </section>
</section>

<x-slide-over id="role-assignment-help" :title="__('Shared roles & permissions')">
    <div class="form-note">
        <strong>{{ __('Roles are shared with eLeave and Core') }}</strong>
        <span>{{ __('Letter-specific overrides do not change a member’s shared role or access in other Syazna modules.') }}</span>
    </div>
    <div class="role-help-copy">
        <p>{{ __('To change a member’s organization role, open') }} <a class="text-action" href="{{ route('admin.members') }}">{{ __('Organization members') }}</a> {{ __('and edit the member profile.') }}</p>
        <p>{{ __('Global super-administrators always retain all Letter permissions. Individual overrides cannot turn them off.') }}</p>
    </div>
</x-slide-over>
@endsection
