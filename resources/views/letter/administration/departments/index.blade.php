@extends('layouts.letter')

@section('title', __('Departments'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('ADMINISTRATION') }}</span>
        <h1>{{ __('Departments') }}</h1>
        <p>{{ __('Manage department lists owned by :organization and its subsidiaries.', ['organization' => $identity['organization']['name']]) }}</p>
    </div>
    <a class="action-button" href="{{ route('admin.departments.index', ['drawer' => 'create']) }}">{{ __('Add department') }}</a>
</section>

<form class="filter-panel" method="get" action="{{ route('admin.departments.index') }}">
    <div class="filter-search">
        <label class="sr-only" for="department-search">{{ __('Search departments') }}</label>
        <input class="form-input" id="department-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('Search department names') }}">
    </div>
    <label class="sr-only" for="department-scope">{{ __('Filter departments by owner') }}</label>
    <select class="form-input" id="department-scope" name="scope">
        <option value="all" @selected($scope === 'all')>{{ __('All owners') }}</option>
        <option value="organization" @selected($scope === 'organization')>{{ $identity['organization']['name'] }}</option>
        @foreach ($subOrganizations as $subOrganization)
            <option value="{{ $subOrganization->id }}" @selected($scope === $subOrganization->id)>
                {{ $subOrganization->name }}{{ $subOrganization->status === 'active' ? '' : ' ('.__('Inactive').')' }}
            </option>
        @endforeach
    </select>
    <a class="secondary-button filter-reset" href="{{ route('admin.departments.index') }}">{{ __('Reset filters') }}</a>
</form>

<section class="data-card">
    @if ($departments->isEmpty())
        <div class="empty-state page-empty-state">
            <h2>{{ __('No departments found') }}</h2>
            <p>{{ __('Create a department for this organization or one of its subsidiaries.') }}</p>
            <a class="text-action" href="{{ route('admin.departments.index', ['drawer' => 'create']) }}">{{ __('Add a department') }}</a>
        </div>
    @else
        <div class="data-card-toolbar">
            <span>{{ number_format($departments->total()) }} {{ trans_choice('{1} department|[2,*] departments', $departments->total()) }}</span>
            @if (count(array_filter($filters)) > 0)
                <span>{{ __('Filtered results') }}</span>
            @endif
        </div>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead>
                    <tr><th>{{ __('Department') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Active members') }}</th><th>{{ __('Actions') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($departments as $department)
                        <tr>
                            <td><strong>{{ $department->name }}</strong></td>
                            <td>{{ $department->sub_organization_name ?: $identity['organization']['name'] }}</td>
                            <td>{{ number_format($department->active_members_count) }}</td>
                            <td><a class="text-action" href="{{ route('admin.departments.index', ['drawer' => 'edit', 'department' => $department->id]) }}">{{ __('Edit') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="table-pagination">{{ $departments->links() }}</div>
    @endif
</section>
<p class="data-card-note">{{ __('Department ownership follows the shared Core organization/subsidiary structure. A department cannot change owners while it has members assigned to the old scope.') }}</p>

<x-slide-over
    id="department-editor"
    :title="$editingDepartment ? __('Edit department') : __('Add department')"
    :open="$drawerOpen"
    data-url-key="drawer"
    :data-url-value="$editingDepartment ? 'edit' : 'create'"
>
    @include('letter.administration.departments.form', [
        'department' => $editingDepartment,
        'subOrganizations' => $departmentOwners,
    ])
    <x-slot name="footer">
        <div class="settings-actions">
            <button class="secondary-button" type="button" data-slide-over-close>{{ __('Cancel') }}</button>
            <button class="action-button" type="submit" form="department-form">{{ $editingDepartment ? __('Save changes') : __('Create department') }}</button>
        </div>
    </x-slot>
</x-slide-over>
@endsection
