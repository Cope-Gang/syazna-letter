@extends('layouts.letter')

@section('title', __('Organizations'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('SYAZNA') }}</span>
        <h1>{{ __('Organizations') }}</h1>
        <p>{{ __('Manage shared Core organizations and subsidiaries for eLeave and Letter.') }}</p>
    </div>
    <button class="action-button" type="button" data-slide-over-open="organization-setup">{{ __('Add organization') }}</button>
</section>

<form class="filter-panel organization-filter-panel" method="get" action="{{ route('syazna.organizations.index') }}">
    <div class="filter-search">
        <label class="sr-only" for="organization-search">{{ __('Search organizations') }}</label>
        <input class="form-input" id="organization-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('Search name, slug, reference code, or industry') }}">
    </div>
    <label class="sr-only" for="organization-status-filter">{{ __('Filter by status') }}</label>
    <select class="form-input" id="organization-status-filter" name="status">
        <option value="">{{ __('All statuses') }}</option>
        @foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $value => $label)
            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ __($label) }}</option>
        @endforeach
    </select>
    <label class="sr-only" for="organization-industry-filter">{{ __('Filter by industry') }}</label>
    <select class="form-input" id="organization-industry-filter" name="industry">
        <option value="">{{ __('All industries') }}</option>
        @foreach ($industries as $industry)
            <option value="{{ $industry }}" @selected(($filters['industry'] ?? '') === $industry)>{{ $industry }}</option>
        @endforeach
    </select>
    <label class="sr-only" for="organization-plan-filter">{{ __('Filter by plan') }}</label>
    <select class="form-input" id="organization-plan-filter" name="plan">
        <option value="">{{ __('All plans') }}</option>
        @foreach (['outsourcing' => 'Outsourcing', 'standalone' => 'Standalone'] as $value => $label)
            <option value="{{ $value }}" @selected(($filters['plan'] ?? '') === $value)>{{ __($label) }}</option>
        @endforeach
    </select>
    <a class="secondary-button filter-reset" href="{{ route('syazna.organizations.index') }}">{{ __('Reset filters') }}</a>
</form>

<section class="data-card">
    <div class="data-card-toolbar">
        <span>{{ number_format($organizations->count()) }} {{ trans_choice('{1} organization|[2,*] organizations', $organizations->count()) }}</span>
        @if ($hasFilters)
            <span>{{ __('Filtered results') }}</span>
        @else
            <span>{{ __('Super administrator') }}</span>
        @endif
    </div>
    @if ($organizations->isEmpty())
        <div class="empty-state page-empty-state">
            @if ($hasFilters)
                <h2>{{ __('No organizations match these filters') }}</h2>
                <p>{{ __('Adjust or reset the filters to see organizations.') }}</p>
                <a class="text-action" href="{{ route('syazna.organizations.index') }}">{{ __('Reset filters') }}</a>
            @else
                <h2>{{ __('No organizations') }}</h2>
                <p>{{ __('Create an organization to start managing its Letter workspace.') }}</p>
            @endif
        </div>
    @else
        <div class="organization-management-list">
            @foreach ($organizations as $organization)
                @php
                    $isCurrentOrganization = $organization->id === $identity['organization']['id'];
                @endphp
                <article class="organization-management-card">
                    <div class="organization-management-heading">
                        <div>
                            <div class="organization-management-title">
                                <h2>{{ $organization->name }}</h2>
                                <span class="status-pill {{ $organization->status === 'active' ? 'status-pill-active' : 'status-pill-inactive' }}">{{ __ (ucfirst($organization->status)) }}</span>
                                @if ($isCurrentOrganization)
                                    <span class="status-pill">{{ __('Currently managing') }}</span>
                                @endif
                            </div>
                            <p class="organization-management-meta">
                                <span>{{ $organization->slug }}</span>
                                <span>{{ __('Reference code') }}: <strong>{{ $organization->letter_entity_code }}</strong></span>
                                <span>{{ __($organization->plan === 'standalone' ? 'Standalone' : 'Outsourcing') }}</span>
                                @if ($organization->industry)
                                    <span>{{ $organization->industry }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="organization-management-actions">
                            <a class="text-action" href="{{ route('syazna.organizations.index', ['drawer' => 'edit', 'organization_id' => $organization->id]) }}">{{ __('Edit organization') }}</a>
                            <a class="text-action" href="{{ route('syazna.organizations.index', ['drawer' => 'subsidiary-create', 'organization_id' => $organization->id]) }}">{{ __('Add subsidiary') }}</a>
                            @if (! $isCurrentOrganization && $organization->status === 'active')
                                <form method="post" action="{{ route('organizations.switch') }}">
                                    @csrf
                                    <input type="hidden" name="organization_id" value="{{ $organization->id }}">
                                    <button class="text-action" type="submit">{{ __('Manage workspace') }}</button>
                                </form>
                            @endif
                            <form method="post" action="{{ route('syazna.organizations.status', $organization->id) }}">
                                @csrf
                                @method('PATCH')
                                <button class="text-action" type="submit">{{ __($organization->status === 'active' ? 'Deactivate' : 'Activate') }}</button>
                            </form>
                        </div>
                    </div>

                    <div class="organization-management-states" aria-label="{{ __('Operating states') }}">
                        <strong>{{ __('Operating states') }}</strong>
                        @forelse ($organization->states as $state)
                            <span class="state-chip"><abbr title="{{ $state->name }}">{{ $state->code }}</abbr></span>
                        @empty
                            <span class="muted-copy">{{ __('No states assigned') }}</span>
                        @endforelse
                    </div>

                    <details class="organization-management-subsidiaries">
                        <summary class="organization-management-subsidiary-heading">
                            <span class="organization-management-subsidiary-heading-copy">
                                <span class="organization-management-subsidiary-heading-title" role="heading" aria-level="3">{{ __('Subsidiaries') }}</span>
                                <span class="organization-management-subsidiary-count">{{ number_format($organization->visible_subsidiaries->count()) }} {{ trans_choice('{1} subsidiary|[2,*] subsidiaries', $organization->visible_subsidiaries->count()) }}</span>
                            </span>
                            <span class="organization-management-subsidiary-toggle">
                                <span class="organization-management-subsidiary-toggle-closed">{{ __('Show subsidiaries') }}</span>
                                <span class="organization-management-subsidiary-toggle-open">{{ __('Hide subsidiaries') }}</span>
                                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                    <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </span>
                        </summary>
                        <div class="organization-management-subsidiary-content">
                            @forelse ($organization->visible_subsidiaries as $subsidiary)
                                <div class="subsidiary-management-row">
                                    <div>
                                        <div class="subsidiary-management-title">
                                            <strong>{{ $subsidiary->name }}</strong>
                                            <span class="status-pill {{ $subsidiary->status === 'active' ? 'status-pill-active' : 'status-pill-inactive' }}">{{ __(ucfirst($subsidiary->status)) }}</span>
                                        </div>
                                        <p class="organization-management-meta">
                                            <span>{{ $subsidiary->slug }}</span>
                                            <span>{{ __('Reference code') }}: <strong>{{ $subsidiary->letter_entity_code }}</strong></span>
                                            <span>{{ __($subsidiary->plan === 'standalone' ? 'Standalone' : 'Outsourcing') }}</span>
                                            @if ($subsidiary->industry)
                                                <span>{{ $subsidiary->industry }}</span>
                                            @endif
                                        </p>
                                        <div class="organization-management-states">
                                            @forelse ($subsidiary->states as $state)
                                                <span class="state-chip"><abbr title="{{ $state->name }}">{{ $state->code }}</abbr></span>
                                            @empty
                                                <span class="muted-copy">{{ __('No states assigned') }}</span>
                                            @endforelse
                                        </div>
                                    </div>
                                    <div class="organization-management-actions">
                                        <a class="text-action" href="{{ route('syazna.organizations.index', ['drawer' => 'subsidiary-edit', 'organization_id' => $organization->id, 'sub_organization_id' => $subsidiary->id]) }}">{{ __('Edit') }}</a>
                                        <form method="post" action="{{ route('syazna.organizations.subsidiaries.status', [$organization->id, $subsidiary->id]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="text-action" type="submit">{{ __($subsidiary->status === 'active' ? 'Deactivate' : 'Activate') }}</button>
                                        </form>
                                    </div>
                                </div>
                            @empty
                                <p class="muted-copy">{{ __('No subsidiaries have been added.') }}</p>
                            @endforelse
                        </div>
                    </details>
                </article>
            @endforeach
        </div>
    @endif
</section>
<p class="data-card-note">{{ __('Organization, subsidiary, state, plan, and security settings are shared with eLeave and Core.') }}</p>

@php
    $organizationInitialStates = old(
        'state_codes',
        $editingOrganization
            ? $editingOrganization->states->pluck('code')->all()
            : array_filter([$states->first()->code ?? null]),
    );
    $subsidiaryInitialStates = old(
        'sub_state_codes',
        $editingSubsidiary?->states->pluck('code')->all() ?? [],
    );
@endphp

<x-slide-over
    id="organization-setup"
    :title="$editingOrganization ? __('Edit organization') : __('Organization setup')"
    :open="$drawerOpen && in_array(request('drawer'), ['create', 'edit'], true)"
    data-url-key="drawer"
    :data-url-value="$editingOrganization ? 'edit' : 'create'"
    data-url-cleanup="organization_id"
>
    <form
        id="organization-setup-form"
        class="settings-form setup-wizard"
        method="post"
        action="{{ $editingOrganization
            ? route('syazna.organizations.update', ['organization' => $editingOrganization->id, 'drawer' => 'edit', 'organization_id' => $editingOrganization->id])
            : route('syazna.organizations.store', ['drawer' => 'create']) }}"
        data-setup-wizard
        data-initial-step="{{ $organizationStep }}"
    >
        @csrf
        @if ($editingOrganization)
            @method('PUT')
        @endif
        <ol class="setup-wizard-progress" aria-label="{{ __('Organization setup steps') }}">
            <li data-wizard-progress>1 <span>{{ __('Basic details') }}</span></li>
            <li data-wizard-progress>2 <span>{{ __('Location') }}</span></li>
            <li data-wizard-progress>3 <span>{{ __('Settings') }}</span></li>
        </ol>

        <section class="setup-wizard-panel" data-wizard-step="1">
            <div class="setup-wizard-intro">
                <h3>{{ __('Basic details') }}</h3>
                <p>{{ __('Identify the organization and its industry.') }}</p>
            </div>
            <div class="form-field">
                <label for="organization-name">{{ __('Organization name') }}</label>
                <input class="form-input" id="organization-name" name="name" value="{{ old('name', $editingOrganization->name ?? '') }}" maxlength="255" required autofocus data-slug-source="organization-slug">
                @error('name') <span class="field-error">{{ $message }}</span> @enderror
            </div>
            <div class="form-field">
                <label for="organization-slug">{{ __('Slug') }}</label>
                <input class="form-input" id="organization-slug" name="slug" value="{{ old('slug', $editingOrganization->slug ?? '') }}" maxlength="100" required pattern="[a-z0-9]+(?:-[a-z0-9]+)*">
                @error('slug') <span class="field-error">{{ $message }}</span> @enderror
            </div>
            <div class="form-field">
                <label for="organization-industry">{{ __('Industry') }}</label>
                <input class="form-input" id="organization-industry" name="industry" value="{{ old('industry', $editingOrganization->industry ?? '') }}" maxlength="100">
                @error('industry') <span class="field-error">{{ $message }}</span> @enderror
            </div>
        </section>

        <section class="setup-wizard-panel" data-wizard-step="2" hidden>
            <div class="setup-wizard-intro">
                <h3>{{ __('Location and status') }}</h3>
                <p>{{ __('Choose every state or federal territory where this organization operates.') }}</p>
            </div>
            <fieldset class="form-field state-selection">
                <legend>{{ __('Operating states') }} <span aria-hidden="true">*</span></legend>
                <div class="state-selection-grid">
                    @foreach ($states as $state)
                        <label class="state-selection-option">
                            <input type="checkbox" name="state_codes[]" value="{{ $state->code }}" @checked(in_array($state->code, $organizationInitialStates, true))>
                            <span>{{ $state->name }} <small>{{ $state->code }}</small></span>
                        </label>
                    @endforeach
                </div>
                <span class="field-error" data-state-error hidden>{{ __('Select at least one operating state.') }}</span>
                @error('state_codes') <span class="field-error">{{ $message }}</span> @enderror
                @error('state_codes.*') <span class="field-error">{{ $message }}</span> @enderror
            </fieldset>
            <div class="form-field">
                <label for="organization-status">{{ __('Status') }}</label>
                <select class="form-input" id="organization-status" name="status" required>
                    <option value="active" @selected(old('status', $editingOrganization->status ?? 'active') === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(old('status', $editingOrganization->status ?? 'active') === 'inactive')>{{ __('Inactive') }}</option>
                </select>
                @error('status') <span class="field-error">{{ $message }}</span> @enderror
            </div>
        </section>

        <section class="setup-wizard-panel" data-wizard-step="3" hidden>
            <div class="setup-wizard-intro">
                <h3>{{ __('Plan and security') }}</h3>
                <p>{{ __('Set the shared service plan and administrator security policy.') }}</p>
            </div>
            <div class="form-field">
                <label for="organization-plan">{{ __('Plan') }}</label>
                <select class="form-input" id="organization-plan" name="plan" required>
                    <option value="outsourcing" @selected(old('plan', $editingOrganization->plan ?? 'outsourcing') === 'outsourcing')>{{ __('Outsourcing') }}</option>
                    <option value="standalone" @selected(old('plan', $editingOrganization->plan ?? 'outsourcing') === 'standalone')>{{ __('Standalone') }}</option>
                </select>
                @error('plan') <span class="field-error">{{ $message }}</span> @enderror
            </div>
            <label class="checkbox-field">
                <input type="hidden" name="require_2fa_for_admin_hr" value="0">
                <input type="checkbox" name="require_2fa_for_admin_hr" value="1" @checked(old('require_2fa_for_admin_hr', (($editingOrganization->require_2fa_for_admin_hr ?? true) ? '1' : '0')) === '1')>
                <span>{{ __('Require two-factor authentication for administrators and HR') }}</span>
            </label>
            @error('require_2fa_for_admin_hr') <span class="field-error">{{ $message }}</span> @enderror
        </section>
    </form>
    <x-slot name="footer">
        <div class="settings-actions setup-wizard-actions">
            <button class="secondary-button" type="button" data-slide-over-close>{{ __('Cancel') }}</button>
            <button class="secondary-button" type="button" data-wizard-prev hidden>{{ __('Back') }}</button>
            <button class="action-button" type="button" data-wizard-next>{{ __('Continue') }}</button>
            <button class="action-button" type="submit" form="organization-setup-form" data-wizard-submit hidden>{{ $editingOrganization ? __('Save organization') : __('Create organization') }}</button>
        </div>
    </x-slot>
</x-slide-over>

<x-slide-over
    id="subsidiary-setup"
    :title="$editingSubsidiary ? __('Edit subsidiary') : __('Subsidiary setup')"
    :open="$drawerOpen && in_array(request('drawer'), ['subsidiary-create', 'subsidiary-edit'], true)"
    data-url-key="drawer"
    :data-url-value="$editingSubsidiary ? 'subsidiary-edit' : 'subsidiary-create'"
    data-url-cleanup="organization_id,sub_organization_id"
>
    @if ($editingOrganization)
        @php
            $subsidiaryParentId = $editingOrganization->id;
        @endphp
        <form
            id="subsidiary-setup-form"
            class="settings-form setup-wizard"
            method="post"
            action="{{ $editingSubsidiary
                ? route('syazna.organizations.subsidiaries.update', ['organization' => $subsidiaryParentId, 'subsidiary' => $editingSubsidiary->id, 'drawer' => 'subsidiary-edit', 'organization_id' => $subsidiaryParentId, 'sub_organization_id' => $editingSubsidiary->id])
                : route('syazna.organizations.subsidiaries.store', ['organization' => $subsidiaryParentId, 'drawer' => 'subsidiary-create', 'organization_id' => $subsidiaryParentId]) }}"
            data-setup-wizard
            data-initial-step="{{ $subsidiaryStep }}"
        >
            @csrf
            @if ($editingSubsidiary)
                @method('PUT')
            @endif
            <ol class="setup-wizard-progress" aria-label="{{ __('Subsidiary setup steps') }}">
                <li data-wizard-progress>1 <span>{{ __('Basic details') }}</span></li>
                <li data-wizard-progress>2 <span>{{ __('Location') }}</span></li>
                <li data-wizard-progress>3 <span>{{ __('Security') }}</span></li>
            </ol>
            <div class="setup-wizard-intro">
                <p>{{ __('Plan and default language inherit from the parent organization.') }}</p>
            </div>

            <section class="setup-wizard-panel" data-wizard-step="1">
                <div class="form-field">
                    <label for="subsidiary-name">{{ __('Subsidiary name') }}</label>
                    <input class="form-input" id="subsidiary-name" name="sub_name" value="{{ old('sub_name', $editingSubsidiary->name ?? '') }}" maxlength="255" required data-slug-source="subsidiary-slug">
                    @error('sub_name') <span class="field-error">{{ $message }}</span> @enderror
                </div>
                <div class="form-field">
                    <label for="subsidiary-slug">{{ __('Slug') }}</label>
                    <input class="form-input" id="subsidiary-slug" name="sub_slug" value="{{ old('sub_slug', $editingSubsidiary->slug ?? '') }}" maxlength="255" required pattern="[a-z0-9]+(?:-[a-z0-9]+)*">
                    @error('sub_slug') <span class="field-error">{{ $message }}</span> @enderror
                </div>
                <div class="form-field">
                    <label for="subsidiary-industry">{{ __('Industry') }}</label>
                    <input class="form-input" id="subsidiary-industry" name="sub_industry" value="{{ old('sub_industry', $editingSubsidiary->industry ?? '') }}" maxlength="255">
                    @error('sub_industry') <span class="field-error">{{ $message }}</span> @enderror
                </div>
            </section>

            <section class="setup-wizard-panel" data-wizard-step="2" hidden>
                <div class="setup-wizard-intro">
                    <h3>{{ __('Operating states and status') }}</h3>
                    <p>{{ __('Select any states where this subsidiary operates.') }}</p>
                </div>
                <fieldset class="form-field state-selection">
                    <legend>{{ __('Operating states') }}</legend>
                    <div class="state-selection-grid">
                        @foreach ($states as $state)
                            <label class="state-selection-option">
                                <input type="checkbox" name="sub_state_codes[]" value="{{ $state->code }}" @checked(in_array($state->code, $subsidiaryInitialStates, true))>
                                <span>{{ $state->name }} <small>{{ $state->code }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    @error('sub_state_codes') <span class="field-error">{{ $message }}</span> @enderror
                    @error('sub_state_codes.*') <span class="field-error">{{ $message }}</span> @enderror
                </fieldset>
                <div class="form-field">
                    <label for="subsidiary-status">{{ __('Status') }}</label>
                    <select class="form-input" id="subsidiary-status" name="sub_status" required>
                        <option value="active" @selected(old('sub_status', $editingSubsidiary->status ?? 'active') === 'active')>{{ __('Active') }}</option>
                        <option value="inactive" @selected(old('sub_status', $editingSubsidiary->status ?? 'active') === 'inactive')>{{ __('Inactive') }}</option>
                    </select>
                    @error('sub_status') <span class="field-error">{{ $message }}</span> @enderror
                </div>
            </section>

            <section class="setup-wizard-panel" data-wizard-step="3" hidden>
                <div class="setup-wizard-intro">
                    <h3>{{ __('Security policy') }}</h3>
                    <p>{{ __('Choose whether subsidiary administrators and HR must use two-factor authentication.') }}</p>
                </div>
                <label class="checkbox-field">
                    <input type="hidden" name="sub_require_2fa_for_admin_hr" value="0">
                    <input type="checkbox" name="sub_require_2fa_for_admin_hr" value="1" @checked(old('sub_require_2fa_for_admin_hr', (($editingSubsidiary->require_2fa_for_admin_hr ?? true) ? '1' : '0')) === '1')>
                    <span>{{ __('Require two-factor authentication for administrators and HR') }}</span>
                </label>
                @error('sub_require_2fa_for_admin_hr') <span class="field-error">{{ $message }}</span> @enderror
            </section>
        </form>
        <x-slot name="footer">
            <div class="settings-actions setup-wizard-actions">
                <button class="secondary-button" type="button" data-slide-over-close>{{ __('Cancel') }}</button>
                <button class="secondary-button" type="button" data-wizard-prev hidden>{{ __('Back') }}</button>
                <button class="action-button" type="button" data-wizard-next>{{ __('Continue') }}</button>
                <button class="action-button" type="submit" form="subsidiary-setup-form" data-wizard-submit hidden>{{ $editingSubsidiary ? __('Save subsidiary') : __('Create subsidiary') }}</button>
            </div>
        </x-slot>
    @else
        <p class="muted-copy">{{ __('Choose an organization before adding a subsidiary.') }}</p>
    @endif
</x-slide-over>
@endsection
