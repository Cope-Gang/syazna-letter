@extends('layouts.letter')

@section('title', __('Templates'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('MAIN') }}</span>
        <h1>{{ __('Letter templates') }}</h1>
        <p>{{ __('Shared templates available to :organization.', ['organization' => $identity['organization']['name']]) }}</p>
    </div>
    @can('create', App\Models\LetterTemplate::class)
        @if ($letterTypes->isNotEmpty())
            <a class="action-button" href="{{ route('templates.create') }}">{{ __('Create template') }}</a>
        @elseif (auth()->user()->can('letter.system.maintenance'))
            <a class="action-button" href="{{ route('maintenance.index') }}">{{ __('Configure letter catalog') }}</a>
        @endif
    @endcan
</section>

<form class="filter-panel" method="get" action="{{ route('templates.index') }}">
    <div class="filter-search">
        <label class="sr-only" for="template-search">{{ __('Search templates') }}</label>
        <input class="form-input" id="template-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('Search title, description, or tag') }}">
    </div>
    <label class="sr-only" for="template-category">{{ __('Filter by category') }}</label>
    <select class="form-input" id="template-category" name="category">
        <option value="">{{ __('All categories') }}</option>
        @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected(($filters['category'] ?? '') === $category->id)>{{ __($category->name) }}</option>
        @endforeach
    </select>
    <label class="sr-only" for="template-letter-type-filter">{{ __('Filter by letter type') }}</label>
    <select class="form-input" id="template-letter-type-filter" name="letter_type_id">
        <option value="">{{ __('All letter types') }}</option>
        @foreach ($letterTypes->groupBy('category_name') as $categoryName => $categoryTypes)
            <optgroup label="{{ __($categoryName) }}">
                @foreach ($categoryTypes as $letterType)
                    <option value="{{ $letterType->id }}" @selected(($filters['letter_type_id'] ?? '') === $letterType->id)>{{ $letterType->name }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <label class="sr-only" for="template-status">{{ __('Filter by status') }}</label>
    <select class="form-input" id="template-status" name="status">
        <option value="">{{ __('All statuses') }}</option>
        @foreach (['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'] as $value => $label)
            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ __($label) }}</option>
        @endforeach
    </select>
    <label class="sr-only" for="template-scope">{{ __('Filter by scope') }}</label>
    <select class="form-input" id="template-scope" name="scope">
        <option value="">{{ __('All scopes') }}</option>
        <option value="all" @selected(($filters['scope'] ?? '') === 'all')>{{ __('All of :organization', ['organization' => $identity['organization']['name']]) }}</option>
        <option value="organization" @selected(($filters['scope'] ?? '') === 'organization')>{{ __('Only :organization', ['organization' => $identity['organization']['name']]) }}</option>
        @foreach ($subOrganizations as $subOrganization)
            <option value="{{ $subOrganization->id }}" @selected(($filters['scope'] ?? '') === $subOrganization->id)>
                {{ $subOrganization->name }}{{ $subOrganization->status === 'active' ? '' : ' ('.__('Inactive').')' }}
            </option>
        @endforeach
    </select>
    <a class="secondary-button filter-reset" href="{{ route('templates.index') }}">{{ __('Reset filters') }}</a>
</form>

@if ($templates->isEmpty())
    <section class="empty-state page-empty-state">
        @if (count(array_filter($filters)) > 0)
            <h2>{{ __('No templates match these filters') }}</h2>
            <p>{{ __('Reset the filters to see all templates in this organization.') }}</p>
            <a class="text-action" href="{{ route('templates.index') }}">{{ __('Reset filters') }}</a>
        @elseif ($letterTypes->isEmpty())
            <h2>{{ __('Letter catalog needs setup') }}</h2>
            <p>{{ __('A Super Admin must add and activate a letter type before templates can be created.') }}</p>
            @can('letter.system.maintenance')
                <a class="text-action" href="{{ route('maintenance.index') }}">{{ __('Open Maintenance') }}</a>
            @endcan
        @else
            <span class="empty-icon" aria-hidden="true">T</span>
            <h2>{{ __('No templates yet') }}</h2>
            <p>{{ __('Your organization’s templates will appear here. Administrators can create the first draft.') }}</p>
            @can('create', App\Models\LetterTemplate::class)
                <a class="text-action" href="{{ route('templates.create') }}">{{ __('Create a template') }}</a>
            @endcan
        @endif
    </section>
@else
    <section class="data-card">
        <div class="data-card-toolbar">
            <span>{{ number_format($templates->total()) }} {{ trans_choice('{1} template|[2,*] templates', $templates->total()) }}</span>
            @if (count(array_filter($filters)) > 0)
                <span>{{ __('Filtered results') }}</span>
            @endif
        </div>
        <div class="table-scroll">
            <table class="workspace-table">
                <thead>
                    <tr><th>{{ __('Template') }}</th><th>{{ __('Scope') }}</th><th>{{ __('Category') }}</th><th>{{ __('Letter type') }}</th><th>{{ __('Tag') }}</th><th>{{ __('Status') }}</th><th>{{ __('Last updated') }}</th><th>{{ __('Actions') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($templates as $template)
                        <tr>
                            <td>
                                <strong>{{ $template->title }}</strong>
                                @if ($template->description)
                                    <small>{{ $template->description }}</small>
                                @endif
                            </td>
                            <td>{{ $template->scope_name }}</td>
                            <td>{{ $template->letter_category_name ? __($template->letter_category_name) : __('Uncategorized') }}</td>
                            <td>{{ $template->letter_type_name ?: __('Uncategorized') }}</td>
                            <td>{{ $template->tag ?: '—' }}</td>
                            <td><span class="status-pill">{{ __(str($template->status)->title()->toString()) }}</span></td>
                            <td>{{ $template->updated_at?->locale(app()->getLocale())->translatedFormat('d M Y') }}</td>
                            <td>
                                <div class="template-row-actions">
                                    <details class="template-download-menu">
                                        <summary class="text-action">{{ __('Download') }}</summary>
                                        <div class="template-download-options">
                                            <a class="text-action" href="{{ route('templates.download', [$template->id, 'pdf']) }}">{{ __('Download PDF') }}</a>
                                            <a class="text-action" href="{{ route('templates.download', [$template->id, 'docx']) }}">{{ __('Download DOCX') }}</a>
                                        </div>
                                    </details>
                                    @can('letter.templates.manage')
                                        <a class="text-action" href="{{ route('templates.edit', $template->id) }}">{{ __('Edit') }}</a>
                                        @if ($template->status !== 'published' && $template->has_published_version === null)
                                            <form method="post" action="{{ route('templates.destroy', $template->id) }}"
                                                class="template-delete-form"
                                                data-confirm="{{ __('Delete this unpublished template? This cannot be undone.') }}"
                                                onsubmit="return window.confirm(this.dataset.confirm)">
                                                @csrf
                                                @method('DELETE')
                                                <button class="text-action template-delete-action" type="submit">{{ __('Delete') }}</button>
                                            </form>
                                        @endif
                                    @endcan
                                    @if ($template->status === 'published')
                                        <a class="text-action" href="{{ route('letter-requests.create', $template->id) }}">{{ __('Request') }}</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="table-pagination">{{ $templates->links() }}</div>
    </section>
@endif
@endsection
