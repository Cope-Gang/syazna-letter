@extends('layouts.letter')

@section('title', __('Create a letter'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('LETTERS') }}</span>
        <h1>{{ __('Create a letter') }}</h1>
        <p>{{ __('Choose any published template and create your letter immediately.') }}</p>
    </div>
</section>

<form class="filter-panel" method="get" action="{{ route('letter-requests.index') }}">
    <div class="filter-search">
        <label class="sr-only" for="letter-template-search">{{ __('Search templates') }}</label>
        <input class="form-input" id="letter-template-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('Search title, description, or letter type') }}">
    </div>
    <label class="sr-only" for="letter-template-category">{{ __('Filter by category') }}</label>
    <select class="form-input" id="letter-template-category" name="category">
        <option value="">{{ __('All categories') }}</option>
        @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected(($filters['category'] ?? '') === $category->id)>{{ __($category->name) }}</option>
        @endforeach
    </select>
    <label class="sr-only" for="letter-template-type">{{ __('Filter by letter type') }}</label>
    <select class="form-input" id="letter-template-type" name="letter_type_id">
        <option value="">{{ __('All letter types') }}</option>
        @foreach ($letterTypes->groupBy('category_name') as $categoryName => $categoryTypes)
            <optgroup label="{{ __($categoryName) }}">
                @foreach ($categoryTypes as $letterType)
                    <option value="{{ $letterType->id }}" @selected(($filters['letter_type_id'] ?? '') === $letterType->id)>{{ $letterType->name }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <label class="sr-only" for="letter-template-scope">{{ __('Filter by scope') }}</label>
    <select class="form-input" id="letter-template-scope" name="scope">
        <option value="">{{ __('All scopes') }}</option>
        <option value="all" @selected(($filters['scope'] ?? '') === 'all')>{{ __('All of :organization', ['organization' => $identity['organization']['name']]) }}</option>
        <option value="organization" @selected(($filters['scope'] ?? '') === 'organization')>{{ __('Only :organization', ['organization' => $identity['organization']['name']]) }}</option>
        @foreach ($subOrganizations as $subOrganization)
            <option value="{{ $subOrganization->id }}" @selected(($filters['scope'] ?? '') === $subOrganization->id)>
                {{ $subOrganization->name }}{{ $subOrganization->status === 'active' ? '' : ' ('.__('Inactive').')' }}
            </option>
        @endforeach
    </select>
    <a class="secondary-button filter-reset" href="{{ route('letter-requests.index') }}">{{ __('Reset filters') }}</a>
</form>

@if ($templates->isEmpty())
    <section class="empty-state page-empty-state">
        @if (count(array_filter($filters)) > 0)
            <h2>{{ __('No letters match these filters') }}</h2>
            <p>{{ __('Reset the filters to see all published templates available to your organization.') }}</p>
            <a class="text-action" href="{{ route('letter-requests.index') }}">{{ __('Reset filters') }}</a>
        @else
            <h2>{{ __('No published templates available') }}</h2>
            <p>{{ __('Ask an administrator or HR member to publish a template before creating a letter.') }}</p>
            @can('letter.templates.manage')
                @if ($letterTypes->isEmpty())
                    @can('letter.system.maintenance')
                        <a class="text-action" href="{{ route('maintenance.index') }}">{{ __('Open Maintenance to configure letter types') }}</a>
                    @else
                        <p>{{ __('Ask a Super Admin to configure this organization\'s letter catalog.') }}</p>
                    @endcan
                @else
                    <a class="text-action" href="{{ route('templates.index') }}">{{ __('Review templates') }}</a>
                @endif
            @else
                @if ($letterTypes->isEmpty())
                    <p>{{ __('Ask a Super Admin to configure this organization\'s letter catalog.') }}</p>
                @endif
            @endcan
        @endif
    </section>
@else
    <section class="data-card">
        <div class="table-scroll">
            <table class="workspace-table">
                <thead>
                    <tr><th>{{ __('Template') }}</th><th>{{ __('Scope') }}</th><th>{{ __('Category') }}</th><th>{{ __('Letter type') }}</th><th>{{ __('Description') }}</th><th>{{ __('Action') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($templates as $template)
                        <tr>
                            <td><strong>{{ $template->title }}</strong></td>
                            <td>{{ $template->scope_name }}</td>
                            <td>{{ $template->letter_category_name ? __($template->letter_category_name) : __('Uncategorized') }}</td>
                            <td>{{ $template->letter_type_name ?: __('Uncategorized') }}</td>
                            <td>{{ $template->description ?: '—' }}</td>
                            <td><a class="text-action" href="{{ route('letter-requests.create', $template->id) }}">{{ __('Create letter') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
@endsection
