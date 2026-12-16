@extends('layouts.letter')

@section('title', __('Maintenance'))

@section('content')
@if ($errors->any() && ! $categoryDrawerOpen && ! $typeDrawerOpen)
    <div class="toast-region" aria-label="{{ __('Notifications') }}">
        <div class="app-toast app-toast--error" role="alert" aria-live="assertive" aria-atomic="true" data-toast data-toast-persistent="true">
            <div class="app-toast-content">
                <strong>{{ __('Please review these errors.') }}</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            <button class="toast-dismiss" type="button" data-toast-dismiss aria-label="{{ __('Dismiss notification') }}">
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            </button>
        </div>
    </div>
@endif

<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('ORGANIZATION CONFIGURATION') }}</span>
        <h1>{{ __('Maintenance') }}</h1>
        <p>{{ __('Manage letter categories, types, and maintenance mode for :organization.', ['organization' => $identity['organization']['name']]) }}</p>
    </div>
    <span class="status-pill">{{ __('Organization configuration') }}</span>
</section>

<section class="maintenance-notice" aria-label="{{ __('Important') }}">
    <strong>{{ __('Organization-scoped settings') }}</strong>
    <p>{{ __('Catalog changes here affect only this organization. Existing templates and generated letters keep their current type references.') }}</p>
</section>

@can('letter.organization.maintenance.manage')
<section class="maintenance-section" aria-labelledby="maintenance-mode-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('ORGANIZATION ACCESS') }}</span>
            <h2 id="maintenance-mode-title">{{ __('Organization maintenance mode') }}</h2>
            <p>{{ __('When enabled, non-Super-Admins in this organization can sign in but are redirected to a maintenance page. Super Admins keep access and can turn this mode off.') }}</p>
        </div>
        <span class="status-pill">{{ $maintenanceModeEnabled ? __('Enabled') : __('Disabled') }}</span>
    </div>
    <section class="data-card system-maintenance-toggle-card">
        <div>
            <strong>{{ $maintenanceModeEnabled ? __('Maintenance mode is on') : __('Maintenance mode is off') }}</strong>
            <p>{{ $maintenanceModeEnabled ? __('Only Super Admins can use this organization\'s Letter workspace right now.') : __('All users with valid access to this organization can use this workspace.') }}</p>
        </div>
        <form method="post" action="{{ route('maintenance.system-mode') }}"
            data-confirm="{{ $maintenanceModeEnabled ? __('Turn off maintenance mode for this organization?') : __('Turn on maintenance mode for this organization? Non-Super-Admin members will be redirected to its maintenance page.') }}"
            onsubmit="return window.confirm(this.dataset.confirm)">
            @csrf
            @method('PATCH')
            <input type="hidden" name="enabled" value="{{ $maintenanceModeEnabled ? '0' : '1' }}">
            <button class="{{ $maintenanceModeEnabled ? 'secondary-button' : 'action-button' }}" type="submit">
                {{ $maintenanceModeEnabled ? __('Disable maintenance mode') : __('Enable maintenance mode') }}
            </button>
        </form>
    </section>
</section>
@endcan

<section class="maintenance-section" aria-labelledby="maintenance-categories-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('ORGANIZATION CATALOG') }}</span>
            <h2 id="maintenance-categories-title">{{ __('Letter categories') }}</h2>
        </div>
        <a class="action-button" href="{{ route('maintenance.index', ['drawer' => 'create-category']) }}">{{ __('Add category') }}</a>
    </div>

    <form class="filter-panel maintenance-filter" method="get" action="{{ route('maintenance.index') }}">
        <div class="filter-search">
            <label class="sr-only" for="maintenance-category-search">{{ __('Search categories') }}</label>
            <input class="form-input" id="maintenance-category-search" name="category_search" value="{{ $filters['category_search'] ?? '' }}" placeholder="{{ __('Search category names') }}">
        </div>
        <label class="sr-only" for="maintenance-category-status">{{ __('Filter categories by status') }}</label>
        <select class="form-input" id="maintenance-category-status" name="category_status">
            @foreach (['all' => 'All statuses', 'active' => 'Active', 'inactive' => 'Inactive'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['category_status'] ?? 'all') === $value)>{{ __($label) }}</option>
            @endforeach
        </select>
        <a class="secondary-button filter-reset" href="{{ route('maintenance.index') }}">{{ __('Reset filters') }}</a>
    </form>

    <section class="data-card">
        @if ($categories->isEmpty())
            <div class="empty-state page-empty-state">
                <h2>{{ __('No categories found') }}</h2>
                <p>{{ __('Add a category to organize letter types, or reset the filters to see existing categories.') }}</p>
                <a class="text-action" href="{{ route('maintenance.index', ['drawer' => 'create-category']) }}">{{ __('Add the first category') }}</a>
            </div>
        @else
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead>
                        <tr><th>{{ __('Category') }}</th><th>{{ __('Letter types') }}</th><th>{{ __('Templates using this category') }}</th><th>{{ __('Status') }}</th><th>{{ __('Actions') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($categories as $category)
                            <tr>
                                <td><strong>{{ $category->name }}</strong></td>
                                <td>{{ number_format($category->types_count) }}</td>
                                <td>{{ number_format($category->templates_count) }}</td>
                                <td><span class="status-pill">{{ $category->is_active ? __('Active') : __('Inactive') }}</span></td>
                                <td>
                                    <div class="template-row-actions">
                                        <a class="text-action" href="{{ route('maintenance.index', ['drawer' => 'edit-category', 'category' => $category->id]) }}">{{ __('Edit') }}</a>
                                        @if ((int) $category->templates_count === 0)
                                            <form method="post" action="{{ route('maintenance.categories.destroy', $category->id) }}"
                                                data-confirm="{{ __('Permanently delete this category and its letter types?') }}"
                                                onsubmit="return window.confirm(this.dataset.confirm)">
                                                @csrf
                                                @method('DELETE')
                                                <button class="text-action" type="submit">{{ __('Delete permanently') }}</button>
                                            </form>
                                        @else
                                            <span class="status-pill" title="{{ __('This category cannot be deleted while templates use it.') }}">{{ __('In use') }}</span>
                                        @endif
                                        <form method="post" action="{{ route('maintenance.categories.status', $category->id) }}"
                                            data-confirm="{{ $category->is_active ? __('Deactivate this category? Active types in it will be hidden from new template choices; existing records will be preserved.') : __('Activate this category and make its active types available again?') }}"
                                            onsubmit="return window.confirm(this.dataset.confirm)">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $category->is_active ? '0' : '1' }}">
                                            <button class="text-action" type="submit">{{ $category->is_active ? __('Deactivate') : __('Activate') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</section>

<section class="maintenance-section" aria-labelledby="maintenance-types-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('ORGANIZATION CATALOG') }}</span>
            <h2 id="maintenance-types-title">{{ __('Letter types') }}</h2>
        </div>
        @if ($allCategories->where('is_active', true)->isNotEmpty())
            <a class="action-button" href="{{ route('maintenance.index', ['drawer' => 'create-type']) }}">{{ __('Add letter type') }}</a>
        @else
            <a class="action-button" href="{{ route('maintenance.index', ['drawer' => 'create-category']) }}">{{ __('Add category') }}</a>
        @endif
    </div>

    <form class="filter-panel maintenance-filter" method="get" action="{{ route('maintenance.index') }}">
        <div class="filter-search">
            <label class="sr-only" for="maintenance-type-search">{{ __('Search letter types') }}</label>
            <input class="form-input" id="maintenance-type-search" name="type_search" value="{{ $filters['type_search'] ?? '' }}" placeholder="{{ __('Search letter type names') }}">
        </div>
        <label class="sr-only" for="maintenance-type-category">{{ __('Filter by category') }}</label>
        <select class="form-input" id="maintenance-type-category" name="type_category">
            <option value="">{{ __('All categories') }}</option>
            @foreach ($allCategories as $category)
                <option value="{{ $category->id }}" @selected(($filters['type_category'] ?? '') === $category->id)>{{ $category->name }}{{ $category->is_active ? '' : ' ('.__('Inactive').')' }}</option>
            @endforeach
        </select>
        <label class="sr-only" for="maintenance-type-status">{{ __('Filter letter types by status') }}</label>
        <select class="form-input" id="maintenance-type-status" name="type_status">
            @foreach (['all' => 'All statuses', 'active' => 'Active', 'inactive' => 'Inactive'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['type_status'] ?? 'all') === $value)>{{ __($label) }}</option>
            @endforeach
        </select>
        <a class="secondary-button filter-reset" href="{{ route('maintenance.index') }}">{{ __('Reset filters') }}</a>
    </form>

    <section class="data-card">
        @if ($types->isEmpty())
            <div class="empty-state page-empty-state">
                <h2>{{ __('No letter types found') }}</h2>
                <p>{{ __('Add a letter type to make it available in template forms, or reset the filters to see existing types.') }}</p>
                @if ($allCategories->where('is_active', true)->isNotEmpty())
                    <a class="text-action" href="{{ route('maintenance.index', ['drawer' => 'create-type']) }}">{{ __('Add the first letter type') }}</a>
                @else
                    <p>{{ __('Create and activate a category before adding letter types.') }}</p>
                @endif
            </div>
        @else
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead>
                        <tr><th>{{ __('Letter type') }}</th><th>{{ __('Category') }}</th><th>{{ __('Templates using this type') }}</th><th>{{ __('Status') }}</th><th>{{ __('Actions') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($types as $type)
                            <tr>
                                <td><strong>{{ $type->name }}</strong></td>
                                <td>{{ $type->category_name }}{{ $type->category_is_active ? '' : ' ('.__('Inactive').')' }}</td>
                                <td>{{ number_format($type->templates_count) }}</td>
                                <td><span class="status-pill">{{ $type->is_active ? __('Active') : __('Inactive') }}</span></td>
                                <td>
                                    <div class="template-row-actions">
                                        <a class="text-action" href="{{ route('maintenance.index', ['drawer' => 'edit-type', 'type' => $type->id]) }}">{{ __('Edit') }}</a>
                                        @if ((int) $type->templates_count === 0)
                                            <form method="post" action="{{ route('maintenance.types.destroy', $type->id) }}"
                                                data-confirm="{{ __('Permanently delete this letter type?') }}"
                                                onsubmit="return window.confirm(this.dataset.confirm)">
                                                @csrf
                                                @method('DELETE')
                                                <button class="text-action" type="submit">{{ __('Delete permanently') }}</button>
                                            </form>
                                        @else
                                            <span class="status-pill" title="{{ __('This letter type cannot be deleted while templates use it.') }}">{{ __('In use') }}</span>
                                        @endif
                                        <form method="post" action="{{ route('maintenance.types.status', $type->id) }}"
                                            data-confirm="{{ $type->is_active ? __('Deactivate this letter type? It will disappear from new template choices and filters. Existing templates and generated letters will remain unchanged.') : __('Activate this letter type and make it available for templates again?') }}"
                                            onsubmit="return window.confirm(this.dataset.confirm)">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $type->is_active ? '0' : '1' }}">
                                            <button class="text-action" type="submit">{{ $type->is_active ? __('Deactivate') : __('Activate') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</section>

<section class="maintenance-section" aria-labelledby="maintenance-audit-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('ORGANIZATION ACTIVITY') }}</span>
            <h2 id="maintenance-audit-title">{{ __('Recent maintenance changes') }}</h2>
        </div>
    </div>
    <section class="data-card">
        @if ($audits->isEmpty())
            <div class="empty-state page-empty-state">
                <h2>{{ __('No maintenance changes yet') }}</h2>
                <p>{{ __('Changes to this organization\'s categories, letter types, and maintenance mode will be recorded here.') }}</p>
            </div>
        @else
            <div class="table-scroll">
                <table class="workspace-table">
                    <thead>
                        <tr><th>{{ __('Date') }}</th><th>{{ __('Actor') }}</th><th>{{ __('Action') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($audits as $audit)
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::parse($audit->created_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</td>
                                <td>{{ $actorNames[$audit->actor_user_id] ?? __('Unavailable') }}</td>
                                <td>{{ __($audit->action) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</section>

<section class="maintenance-section" aria-labelledby="maintenance-other-settings-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('SYSTEM DEFAULTS') }}</span>
            <h2 id="maintenance-other-settings-title">{{ __('Other system settings') }}</h2>
        </div>
    </div>
    <p class="data-card-note">{{ __('No other user-facing global defaults are currently intended for editing here. Permission rules, workflow states, output formats, and document rendering behavior remain controlled by the application.') }}</p>
</section>

<x-slide-over
    id="maintenance-category-editor"
    :title="$editingCategory ? __('Edit category') : __('Add category')"
    :open="$categoryDrawerOpen"
    data-url-key="drawer"
    :data-url-value="$editingCategory ? 'edit-category' : 'create-category'"
>
    <form id="maintenance-category-form" class="settings-form" method="post"
        action="{{ $editingCategory ? route('maintenance.categories.update', $editingCategory->id) : route('maintenance.categories.store') }}">
        @csrf
        @if ($editingCategory)
            @method('PUT')
        @endif
        <div class="form-field">
            <label for="maintenance-category-name">{{ __('Display name') }}</label>
            <input class="form-input" id="maintenance-category-name" name="name" value="{{ old('name', $editingCategory->name ?? '') }}" maxlength="100" required>
            @error('name') <p class="field-error" role="alert">{{ $message }}</p> @enderror
        </div>
    </form>
    <x-slot name="footer">
        <div class="settings-actions">
            <a class="secondary-button" href="{{ route('maintenance.index') }}">{{ __('Cancel') }}</a>
            <button class="action-button" type="submit" form="maintenance-category-form">{{ $editingCategory ? __('Save changes') : __('Create category') }}</button>
        </div>
    </x-slot>
</x-slide-over>

<x-slide-over
    id="maintenance-type-editor"
    :title="$editingType ? __('Edit letter type') : __('Add letter type')"
    :open="$typeDrawerOpen"
    data-url-key="drawer"
    :data-url-value="$editingType ? 'edit-type' : 'create-type'"
>
    <form id="maintenance-type-form" class="settings-form" method="post"
        action="{{ $editingType ? route('maintenance.types.update', $editingType->id) : route('maintenance.types.store') }}">
        @csrf
        @if ($editingType)
            @method('PUT')
        @endif
        <div class="form-field">
            <label for="maintenance-type-name">{{ __('Display name') }}</label>
            <input class="form-input" id="maintenance-type-name" name="name" value="{{ old('name', $editingType->name ?? '') }}" maxlength="160" required>
            @error('name') <p class="field-error" role="alert">{{ $message }}</p> @enderror
        </div>
        <div class="form-field">
            <label for="maintenance-type-category">{{ __('Category') }}</label>
            <select class="form-input" id="maintenance-type-category" name="category_id" required>
                <option value="">{{ __('Choose a category') }}</option>
                @foreach ($typeCategories as $category)
                    @if ($category->is_active || ($editingType && $category->id === $editingType->category_id))
                        <option value="{{ $category->id }}" @selected(old('category_id', $editingType->category_id ?? '') === $category->id)>{{ $category->name }}{{ $category->is_active ? '' : ' ('.__('Inactive').')' }}</option>
                    @endif
                @endforeach
            </select>
            @error('category_id') <p class="field-error" role="alert">{{ $message }}</p> @enderror
        </div>
        @if ($editingType && $editingType->is_active && ! $editingType->category_is_active)
            <p class="form-help">{{ __('This type is hidden from new template choices while its category is inactive. Activate the category to make it available again.') }}</p>
        @endif
    </form>
    <x-slot name="footer">
        <div class="settings-actions">
            <a class="secondary-button" href="{{ route('maintenance.index') }}">{{ __('Cancel') }}</a>
            <button class="action-button" type="submit" form="maintenance-type-form">{{ $editingType ? __('Save changes') : __('Create letter type') }}</button>
        </div>
    </x-slot>
</x-slide-over>
@endsection
