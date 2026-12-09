@extends('layouts.letter')

@section('title', __('Members'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('ADMINISTRATION') }}</span>
        <h1>{{ __('Organization members') }}</h1>
        <p>{{ __('People and roles are read from the shared Syazna organization directory.') }}</p>
    </div>
</section>

<form class="filter-panel member-filter-panel" method="get" action="{{ route('admin.members') }}">
    <div class="filter-search">
        <label class="sr-only" for="member-search">{{ __('Search organization members') }}</label>
        <input class="form-input" id="member-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('Search name or email') }}">
    </div>
    <label class="sr-only" for="member-role">{{ __('Filter by role') }}</label>
    <select class="form-input" id="member-role" name="role">
        <option value="">{{ __('All roles') }}</option>
        @foreach (['admin' => 'Administrator', 'hr' => 'HR', 'manager' => 'Manager', 'supervisor' => 'Supervisor', 'employee' => 'Employee'] as $value => $label)
            <option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ __($label) }}</option>
        @endforeach
    </select>
    <label class="sr-only" for="member-status">{{ __('Filter by membership status') }}</label>
    <select class="form-input" id="member-status" name="status">
        <option value="">{{ __('All membership statuses') }}</option>
        @foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $value => $label)
            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ __($label) }}</option>
        @endforeach
    </select>
    <a class="secondary-button filter-reset" href="{{ route('admin.members') }}">{{ __('Reset filters') }}</a>
</form>

<section class="data-card">
    @if ($members->isEmpty())
        <div class="empty-state page-empty-state">
            <h2>{{ __('No organization members found') }}</h2>
            <p>{{ __('Active Syazna memberships for this organization will appear here.') }}</p>
        </div>
    @else
        <div class="data-card-toolbar">
            <span>{{ number_format($members->total()) }} {{ trans_choice('{1} member|[2,*] members', $members->total()) }}</span>
            @if (count(array_filter($filters)) > 0)
                <span>{{ __('Filtered results') }}</span>
            @endif
        </div>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead>
                    <tr>
                        <th>{{ __('Member') }}</th><th>{{ __('Organization role') }}</th><th>{{ __('Account') }}</th><th>{{ __('Membership') }}</th>
                        @if ($canManageMembers)<th>{{ __('Actions') }}</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td><strong>{{ $member->name }}</strong><small>{{ $member->email }}</small></td>
                            <td>{{ __(str($member->role)->replace('_', ' ')->title()->toString()) }}</td>
                            <td><span class="status-pill">{{ __(str($member->user_status)->title()->toString()) }}</span></td>
                            <td><span class="status-pill">{{ __(str($member->membership_status)->title()->toString()) }}</span></td>
                            @if ($canManageMembers)
                                <td>
                                    <a
                                        class="text-action"
                                        href="{{ route('admin.members', ['drawer' => 'edit', 'membership' => $member->id]) }}"
                                    >{{ __('Edit member') }}</a>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="table-pagination">{{ $members->links() }}</div>
    @endif
</section>

@if ($canManageMembers && $editingMember)
    <x-slide-over
        id="member-editor"
        :title="__('Edit organization member')"
        :open="$drawerOpen"
        data-url-key="drawer"
        data-url-value="edit"
        data-url-cleanup="membership"
    >
        @php
            $memberWizardFields = [
                1 => ['name'],
                2 => ['identification_type', 'identification_number', 'phone_number', 'gender', 'marital_status', 'home_address'],
                3 => ['role', 'status', 'sub_organization_id', 'department_id', 'employee_no', 'job_title_id', 'join_date', 'probation_end_date', 'is_executive'],
                4 => ['supervisor_membership_id', 'manager_membership_id'],
            ];
            $memberWizardStep = 1;
            foreach ($memberWizardFields as $step => $fields) {
                foreach ($fields as $field) {
                    if ($errors->has($field)) {
                        $memberWizardStep = $step;
                        break 2;
                    }
                }
            }
        @endphp
        <form
            id="member-form"
            class="settings-form member-editor-form setup-wizard"
            method="post"
            action="{{ route('admin.members.update', $editingMember->id) }}"
            data-setup-wizard
            data-initial-step="{{ $memberWizardStep }}"
        >
            @csrf
            @method('put')
            <ol class="setup-wizard-progress member-setup-progress" aria-label="{{ __('Member setup steps') }}">
                <li data-wizard-progress>1 <span>{{ __('Account') }}</span></li>
                <li data-wizard-progress>2 <span>{{ __('Personal') }}</span></li>
                <li data-wizard-progress>3 <span>{{ __('Employment') }}</span></li>
                <li data-wizard-progress>4 <span>{{ __('Reporting') }}</span></li>
            </ol>
            <section class="setup-wizard-panel" data-wizard-step="1">
                <div class="setup-wizard-intro">
                    <h3>{{ __('Account') }}</h3>
                    <p>{{ __('Update the shared account profile and confirm the member’s name.') }}</p>
                </div>
                <div class="form-field">
                    <label for="member-name">{{ __('Full name') }}</label>
                    <input class="form-input" id="member-name" name="name" value="{{ old('name', $editingMember->name ?? '') }}" maxlength="255" autocomplete="name" required>
                    @error('name')
                        <span class="field-error">{{ $message }}</span>
                    @enderror
                </div>
            </section>
            <section class="setup-wizard-panel" data-wizard-step="2" hidden>
                <div class="setup-wizard-intro">
                    <h3>{{ __('Personal information') }}</h3>
                    <p>{{ __('Add identification and contact details for the shared Core membership.') }}</p>
                </div>
            <fieldset class="member-form-section">
                <legend>{{ __('Personal details') }}</legend>
                <div class="member-form-grid">
                    <div class="form-field">
                        <label for="member-identification-type">{{ __('Identification type') }}</label>
                        <select class="form-input" id="member-identification-type" name="identification_type">
                            <option value="">{{ __('Not provided') }}</option>
                            <option value="ic" @selected(old('identification_type', $editingMember->identification_type ?? '') === 'ic')>{{ __('IC') }}</option>
                            <option value="passport" @selected(old('identification_type', $editingMember->identification_type ?? '') === 'passport')>{{ __('Passport') }}</option>
                        </select>
                        @error('identification_type')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-identification-number">{{ __('IC / passport number') }}</label>
                        <input class="form-input" id="member-identification-number" name="identification_number" value="{{ old('identification_number', $editingMember->identification_number ?? '') }}" maxlength="100" autocomplete="off">
                        @error('identification_number')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-phone-number">{{ __('Phone number') }}</label>
                        <input class="form-input" id="member-phone-number" name="phone_number" type="tel" value="{{ old('phone_number', $editingMember->phone_number ?? '') }}" maxlength="30" autocomplete="tel">
                        @error('phone_number')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-gender">{{ __('Gender') }}</label>
                        <select class="form-input" id="member-gender" name="gender">
                            <option value="">{{ __('Not provided') }}</option>
                            <option value="male" @selected(old('gender', $editingMember->gender ?? '') === 'male')>{{ __('Male') }}</option>
                            <option value="female" @selected(old('gender', $editingMember->gender ?? '') === 'female')>{{ __('Female') }}</option>
                        </select>
                        @error('gender')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-marital-status">{{ __('Marital status') }}</label>
                        <select class="form-input" id="member-marital-status" name="marital_status">
                            <option value="">{{ __('Not provided') }}</option>
                            @foreach (['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('marital_status', $editingMember->marital_status ?? '') === $value)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        @error('marital_status')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
                <div class="form-field">
                    <label for="member-home-address">{{ __('Home address') }}</label>
                    <textarea class="form-input" id="member-home-address" name="home_address" rows="3" maxlength="2000" autocomplete="street-address">{{ old('home_address', $editingMember->home_address ?? '') }}</textarea>
                    @error('home_address')
                        <span class="field-error">{{ $message }}</span>
                    @enderror
                </div>
            </fieldset>
            </section>
            <section class="setup-wizard-panel" data-wizard-step="3" hidden>
                <div class="setup-wizard-intro">
                    <h3>{{ __('Employment') }}</h3>
                    <p>{{ __('Set the member’s role and organization placement, then review employment details.') }}</p>
                </div>
            <fieldset class="member-form-section">
                <legend>{{ __('Organization placement') }}</legend>
                <div class="member-form-grid">
                    <div class="form-field">
                        <label for="member-role-editor">{{ __('Organization role') }}</label>
                        <select class="form-input" id="member-role-editor" name="role" required>
                            @foreach ($roleOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('role', $editingMember->role ?? 'employee') === $value)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        @error('role')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-status">{{ __('Membership status') }}</label>
                        <select class="form-input" id="member-status" name="status" required disabled>
                            <option value="active" @selected(old('status', $editingMember->status ?? 'active') === 'active')>{{ __('Active') }}</option>
                            <option value="inactive" @selected(old('status', $editingMember->status ?? 'active') === 'inactive')>{{ __('Inactive') }}</option>
                        </select>
                        @error('status')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-sub-organization">{{ __('Subsidiary') }}</label>
                        <select class="form-input" id="member-sub-organization" name="sub_organization_id" data-member-subsidiary>
                            <option value="">{{ __('Organization-wide') }}</option>
                            @foreach ($subOrganizations as $subOrganization)
                                <option value="{{ $subOrganization->id }}" @selected(old('sub_organization_id', $editingMember->sub_organization_id ?? '') === $subOrganization->id)>
                                    {{ $subOrganization->name }}{{ $subOrganization->status === 'active' ? '' : ' ('.__('Inactive').')' }}
                                </option>
                            @endforeach
                        </select>
                        @error('sub_organization_id')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-department">{{ __('Department') }}</label>
                        <select class="form-input" id="member-department" name="department_id" data-subsidiary-select>
                            <option value="">{{ __('No department') }}</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" data-subsidiary="{{ $department->sub_organization_id ?? '' }}" @selected(old('department_id', $editingMember->department_id ?? '') === $department->id)>
                                    {{ $department->name }}{{ $department->sub_organization_id ? ' · '.($subOrganizations->firstWhere('id', $department->sub_organization_id)?->name ?? __('Subsidiary')) : ' · '.__('Organization-wide') }}
                                </option>
                            @endforeach
                        </select>
                        @error('department_id')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </fieldset>
            <fieldset class="member-form-section">
                <legend>{{ __('Employment details') }}</legend>
                <div class="member-form-grid">
                    <div class="form-field">
                        <label for="member-employee-no">{{ __('Employee number') }}</label>
                        <input class="form-input" id="member-employee-no" name="employee_no" value="{{ old('employee_no', $editingMember->employee_no ?? '') }}" maxlength="50">
                        @error('employee_no')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-job-title-id">{{ __('Job title') }}</label>
                        <select class="form-input" id="member-job-title-id" name="job_title_id" data-subsidiary-select>
                            <option value="">{{ __('Not assigned') }}</option>
                            @foreach ($jobTitles as $jobTitle)
                                <option value="{{ $jobTitle->id }}" data-subsidiary="{{ $jobTitle->sub_organization_id ?? '' }}" @selected(old('job_title_id', $editingMember->job_title_id ?? '') === $jobTitle->id)>
                                    {{ $jobTitle->name }}{{ $jobTitle->sub_organization_name ? ' · '.$jobTitle->sub_organization_name : ' · '.__('Organization-wide') }}
                                </option>
                            @endforeach
                        </select>
                        @error('job_title_id')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-join-date">{{ __('Join date') }}</label>
                        <input class="form-input" id="member-join-date" name="join_date" type="date" value="{{ old('join_date', isset($editingMember->join_date) ? substr($editingMember->join_date, 0, 10) : now()->toDateString()) }}" required>
                        @error('join_date')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-probation-end-date">{{ __('Probation end date') }}</label>
                        <input class="form-input" id="member-probation-end-date" name="probation_end_date" type="date" value="{{ old('probation_end_date', isset($editingMember->probation_end_date) ? substr($editingMember->probation_end_date, 0, 10) : '') }}">
                        @error('probation_end_date')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <label class="form-field member-executive-field" for="member-is-executive">
                        <span>{{ __('Executive') }}</span>
                        <input id="member-is-executive" name="is_executive" type="checkbox" value="1" @checked((bool) old('is_executive', $editingMember->is_executive ?? false))>
                    </label>
                </div>
            </fieldset>
            </section>
            <section class="setup-wizard-panel" data-wizard-step="4" hidden>
                <div class="setup-wizard-intro">
                    <h3>{{ __('Reporting lines') }}</h3>
                    <p>{{ __('Choose the member’s supervisor and manager before saving.') }}</p>
                </div>
            <fieldset class="member-form-section">
                <legend>{{ __('Reporting lines') }}</legend>
                <div class="member-form-grid">
                    <div class="form-field">
                        <label for="member-supervisor">{{ __('Supervisor') }}</label>
                        <select class="form-input" id="member-supervisor" name="supervisor_membership_id">
                            <option value="">{{ __('No supervisor') }}</option>
                            @foreach ($reportingMembers as $reportingMember)
                                <option value="{{ $reportingMember->id }}" @selected(old('supervisor_membership_id', $editingMember->supervisor_membership_id ?? '') === $reportingMember->id)>
                                    {{ $reportingMember->name }} · {{ __(str($reportingMember->role)->title()->toString()) }}{{ $reportingMember->status === 'active' ? '' : ' ('.__('Inactive').')' }}
                                </option>
                            @endforeach
                        </select>
                        @error('supervisor_membership_id')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                    <div class="form-field">
                        <label for="member-manager">{{ __('Manager') }}</label>
                        <select class="form-input" id="member-manager" name="manager_membership_id">
                            <option value="">{{ __('No manager') }}</option>
                            @foreach ($reportingMembers as $reportingMember)
                                <option value="{{ $reportingMember->id }}" @selected(old('manager_membership_id', $editingMember->manager_membership_id ?? '') === $reportingMember->id)>
                                    {{ $reportingMember->name }} · {{ __(str($reportingMember->role)->title()->toString()) }}{{ $reportingMember->status === 'active' ? '' : ' ('.__('Inactive').')' }}
                                </option>
                            @endforeach
                        </select>
                        @error('manager_membership_id')
                            <span class="field-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </fieldset>
            </section>
        </form>
        <x-slot name="footer">
            <div class="settings-actions setup-wizard-actions">
                <button class="secondary-button" type="button" data-slide-over-close>{{ __('Cancel') }}</button>
                <button class="secondary-button" type="button" data-wizard-prev hidden>{{ __('Back') }}</button>
                <button class="action-button" type="button" data-wizard-next>{{ __('Continue') }}</button>
                <button class="action-button" type="submit" form="member-form" data-wizard-submit hidden>{{ __('Save member') }}</button>
            </div>
        </x-slot>
    </x-slide-over>
@endif
@endsection
