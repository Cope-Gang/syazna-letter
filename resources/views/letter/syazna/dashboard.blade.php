@extends('layouts.letter')

@section('title', __('Super admin dashboard'))

@section('content')
@php
    $maximumActivity = max(1, max(array_column($letterActivity, 'count')));
@endphp

<div class="super-admin-dashboard">
    <section class="super-admin-hero">
        <div class="super-admin-hero-copy">
            <span class="super-admin-eyebrow">{{ __('SYAZNA PLATFORM') }}</span>
            <h1>{{ __('Super admin dashboard') }}</h1>
            <p>{{ __('Monitor platform health, organization growth, and letter activity from one place.') }}</p>
        </div>
        <a class="super-admin-hero-action" href="{{ route('syazna.organizations.index') }}">
            {{ __('Manage organizations') }}
            <span aria-hidden="true">&rarr;</span>
        </a>
        <div class="super-admin-hero-orbit" aria-hidden="true"></div>
    </section>

    <section class="super-admin-stat-grid" aria-label="{{ __('Platform statistics') }}">
        <article class="super-admin-stat-card stat-organizations">
            <span class="super-admin-stat-label">{{ __('Organizations') }}</span>
            <strong>{{ number_format($statistics['organizations']) }}</strong>
            <span class="super-admin-stat-note">{{ __(':count active', ['count' => number_format($statistics['activeOrganizations'])]) }}</span>
        </article>
        <article class="super-admin-stat-card stat-accounts">
            <span class="super-admin-stat-label">{{ __('User accounts') }}</span>
            <strong>{{ number_format($statistics['userAccounts']) }}</strong>
            <span class="super-admin-stat-note">{{ __(':count active', ['count' => number_format($statistics['activeAccounts'])]) }}</span>
        </article>
        <article class="super-admin-stat-card stat-subsidiaries">
            <span class="super-admin-stat-label">{{ __('Subsidiaries') }}</span>
            <strong>{{ number_format($statistics['subOrganizations']) }}</strong>
            <span class="super-admin-stat-note">{{ __('Across all organizations') }}</span>
        </article>
        <article class="super-admin-stat-card stat-admins">
            <span class="super-admin-stat-label">{{ __('Super admins') }}</span>
            <strong>{{ number_format($statistics['superAdmins']) }}</strong>
            <span class="super-admin-stat-note">{{ __('Platform administrators') }}</span>
        </article>
        <article class="super-admin-stat-card stat-templates">
            <span class="super-admin-stat-label">{{ __('Total templates') }}</span>
            <strong>{{ number_format($statistics['templates']) }}</strong>
            <span class="super-admin-stat-note">{{ __(':count published', ['count' => number_format($statistics['publishedTemplates'])]) }}</span>
        </article>
        <article class="super-admin-stat-card stat-drafts">
            <span class="super-admin-stat-label">{{ __('Draft templates') }}</span>
            <strong>{{ number_format($statistics['draftTemplates']) }}</strong>
            <span class="super-admin-stat-note">{{ __('Across all organizations') }}</span>
        </article>
        <article class="super-admin-stat-card stat-published">
            <span class="super-admin-stat-label">{{ __('Published templates') }}</span>
            <strong>{{ number_format($statistics['publishedTemplates']) }}</strong>
            <span class="super-admin-stat-note">{{ __('Available for letter requests') }}</span>
        </article>
        <article class="super-admin-stat-card stat-letters">
            <span class="super-admin-stat-label">{{ __('Generated letters') }}</span>
            <strong>{{ number_format($statistics['generatedLetters']) }}</strong>
            <span class="super-admin-stat-note">{{ __('All time') }}</span>
        </article>
        <article class="super-admin-stat-card stat-recent-letters">
            <span class="super-admin-stat-label">{{ __('Letters in the last 30 days') }}</span>
            <strong>{{ number_format($statistics['generatedLettersLast30Days']) }}</strong>
            <span class="super-admin-stat-note">{{ __('Platform-wide activity') }}</span>
        </article>
    </section>

    <section class="super-admin-overview-grid">
        <article class="super-admin-panel super-admin-activity-panel">
            <div class="super-admin-panel-heading">
                <div>
                    <span class="super-admin-section-kicker">{{ __('USAGE') }}</span>
                    <h2>{{ __('Letter activity') }}</h2>
                    <p>{{ __('Generated letters over the last seven days.') }}</p>
                </div>
                <span class="super-admin-panel-period">{{ __('Last 7 days') }}</span>
            </div>
            <div class="super-admin-activity-chart" role="list" aria-label="{{ __('Generated letters by day') }}">
                @foreach ($letterActivity as $day)
                    @php
                        $barHeight = $day['count'] === 0 ? 3 : max(12, (int) round($day['count'] / $maximumActivity * 100));
                    @endphp
                    <div class="super-admin-activity-day" role="listitem" aria-label="{{ $day['date'] }}: {{ trans_choice(':count letter|:count letters', $day['count'], ['count' => number_format($day['count'])]) }}">
                        <strong>{{ number_format($day['count']) }}</strong>
                        <div class="super-admin-activity-track">
                            <span style="height: {{ $barHeight }}%"></span>
                        </div>
                        <span class="super-admin-activity-label">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </article>

        <article class="super-admin-panel super-admin-attention-panel">
            <div class="super-admin-panel-heading">
                <div>
                    <span class="super-admin-section-kicker">{{ __('OPERATIONS') }}</span>
                    <h2>{{ __('Needs attention') }}</h2>
                    <p>{{ __('A few platform-wide checks.') }}</p>
                </div>
            </div>
            <a class="super-admin-check-row" href="{{ route('maintenance.index') }}">
                <span class="super-admin-check-icon check-maintenance" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z" stroke="currentColor" stroke-width="1.6"/><path d="m19.4 15 .1.1a1.8 1.8 0 1 1-2.5 2.5l-.1-.1a1.8 1.8 0 0 0-3 .9v.2a1.8 1.8 0 1 1-3.6 0v-.2a1.8 1.8 0 0 0-3-.9l-.1.1a1.8 1.8 0 1 1-2.5-2.5l.1-.1a1.8 1.8 0 0 0-.9-3h-.2a1.8 1.8 0 1 1 0-3.6h.2a1.8 1.8 0 0 0 .9-3l-.1-.1a1.8 1.8 0 1 1 2.5-2.5l.1.1a1.8 1.8 0 0 0 3-.9v-.2a1.8 1.8 0 1 1 3.6 0v.2a1.8 1.8 0 0 0 3 .9l.1-.1a1.8 1.8 0 1 1 2.5 2.5l-.1.1a1.8 1.8 0 0 0 .9 3h.2a1.8 1.8 0 1 1 0 3.6h-.2a1.8 1.8 0 0 0-.9 3Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>
                </span>
                <span class="super-admin-check-copy">
                    <strong>{{ __('Organizations in maintenance') }}</strong>
                    <small>{{ __('Maintenance mode is enabled') }}</small>
                </span>
                <span class="super-admin-check-count">{{ number_format($statistics['organizationsInMaintenance']) }}</span>
            </a>
            <a class="super-admin-check-row" href="{{ route('syazna.organizations.index') }}">
                <span class="super-admin-check-icon check-templates" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><path d="M7 3.75h7.5L19 8.3v11.95H7a2 2 0 0 1-2-2V5.75a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M14 4v5h5M9 13h6m-6 3.5h6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <span class="super-admin-check-copy">
                    <strong>{{ __('Organizations without published templates') }}</strong>
                    <small>{{ __('Active organizations that may need setup') }}</small>
                </span>
                <span class="super-admin-check-count">{{ number_format($statistics['organizationsWithoutPublishedTemplates']) }}</span>
            </a>
            <div class="super-admin-check-row">
                <span class="super-admin-check-icon check-accounts" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"><path d="M16 20v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V20m15-8a3 3 0 1 0-1.2-5.75M21 20v-1.5a4 4 0 0 0-2.8-3.82M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                </span>
                <span class="super-admin-check-copy">
                    <strong>{{ __('Inactive accounts') }}</strong>
                    <small>{{ __('Accounts not currently active') }}</small>
                </span>
                <span class="super-admin-check-count">{{ number_format($statistics['userAccounts'] - $statistics['activeAccounts']) }}</span>
            </div>
        </article>
    </section>

    <section class="super-admin-panel super-admin-organizations-panel">
        <div class="super-admin-panel-heading">
            <div>
                <span class="super-admin-section-kicker">{{ __('ON THE PLATFORM') }}</span>
                <h2>{{ __('Organization overview') }}</h2>
                <p>{{ __('Compare active members, published templates, and recent letters. Expand a row to see subsidiaries.') }}</p>
            </div>
            <a class="super-admin-inline-link" href="{{ route('syazna.organizations.index') }}">{{ __('View all organizations') }} <span aria-hidden="true">&rarr;</span></a>
        </div>

        <form class="super-admin-org-filters" method="get" action="{{ route('syazna.super-admin.dashboard') }}">
            <label class="super-admin-org-filter-field">
                <span>{{ __('Search') }}</span>
                <input
                    type="search"
                    name="search"
                    value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('Organization or subsidiary') }}"
                    autocomplete="off"
                >
            </label>
            <label class="super-admin-org-filter-field">
                <span>{{ __('Status') }}</span>
                <select name="status">
                    <option value="">{{ __('All statuses') }}</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>{{ __('Inactive') }}</option>
                </select>
            </label>
            <label class="super-admin-org-filter-field">
                <span>{{ __('Organization type') }}</span>
                <select name="type">
                    <option value="">{{ __('All types') }}</option>
                    <option value="internal" @selected(($filters['type'] ?? '') === 'internal')>{{ __('Internal') }}</option>
                    <option value="customer" @selected(($filters['type'] ?? '') === 'customer')>{{ __('Customer') }}</option>
                </select>
            </label>
            <button class="super-admin-filter-button" type="submit">{{ __('Apply filters') }}</button>
            @if ($hasOrganizationFilters)
                <a class="super-admin-clear-filters" href="{{ route('syazna.super-admin.dashboard') }}">{{ __('Clear') }}</a>
            @endif
        </form>

        @if ($organizations->count() === 0)
            <div class="super-admin-empty-state">
                {{ $hasOrganizationFilters ? __('No organizations match these filters.') : __('No organizations have been added yet.') }}
            </div>
        @else
            <div class="super-admin-org-overview">
                <div class="super-admin-org-overview-header" aria-hidden="true">
                    <div class="super-admin-org-overview-header-main">
                        <span>{{ __('Organization') }}</span>
                        <span>{{ __('Active members') }}</span>
                        <span>{{ __('Published / total templates') }}</span>
                        <span>{{ __('Letters · 30 days') }}</span>
                    </div>
                    <span>{{ __('Workspace') }}</span>
                </div>
                @foreach ($organizations as $organization)
                    <div class="super-admin-org-entry">
                        <details class="super-admin-org-card">
                            <summary class="super-admin-org-summary">
                                <span class="super-admin-org-identity">
                                    <span class="super-admin-organization-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($organization->name, 0, 1)) }}</span>
                                    <span class="super-admin-organization-name">
                                        <strong>{{ $organization->name }}</strong>
                                        <small>
                                            <span class="super-admin-status-badge {{ $organization->status === 'active' ? 'is-active' : 'is-inactive' }}">{{ __($organization->status) }}</span>
                                            @if ($organization->maintenance_enabled)
                                                <span class="super-admin-status-badge is-maintenance">{{ __('Maintenance') }}</span>
                                            @endif
                                            <span>{{ trans_choice(':count subsidiary|:count subsidiaries', $organization->subsidiaries->count(), ['count' => number_format($organization->subsidiaries->count())]) }}</span>
                                        </small>
                                    </span>
                                </span>
                                <span class="super-admin-org-metric" data-label="{{ __('Active members') }}">{{ number_format($organization->active_members) }}</span>
                                <span class="super-admin-org-metric" data-label="{{ __('Published / total templates') }}">
                                    <strong>{{ number_format($organization->published_templates) }}</strong><span> / {{ number_format($organization->total_templates) }}</span>
                                </span>
                                <span class="super-admin-org-metric" data-label="{{ __('Letters · 30 days') }}">{{ number_format($organization->recent_letters) }}</span>
                            </summary>

                            <div class="super-admin-subsidiary-list">
                                @forelse ($organization->subsidiaries as $subsidiary)
                                    <div class="super-admin-subsidiary-row">
                                        <span class="super-admin-subsidiary-identity">
                                            <span class="super-admin-subsidiary-branch" aria-hidden="true"></span>
                                            <span>
                                                <strong>{{ $subsidiary->name }}</strong>
                                                <small class="super-admin-status-badge {{ $subsidiary->status === 'active' ? 'is-active' : 'is-inactive' }}">{{ __($subsidiary->status) }}</small>
                                            </span>
                                        </span>
                                        <span class="super-admin-org-metric" data-label="{{ __('Active members') }}">{{ number_format($subsidiary->active_members) }}</span>
                                        <span class="super-admin-org-metric" data-label="{{ __('Published / total templates') }}">
                                            <strong>{{ number_format($subsidiary->published_templates) }}</strong><span> / {{ number_format($subsidiary->total_templates) }}</span>
                                        </span>
                                        <span class="super-admin-org-metric" data-label="{{ __('Letters · 30 days') }}">{{ number_format($subsidiary->recent_letters) }}</span>
                                    </div>
                                @empty
                                    <p class="super-admin-no-subsidiaries">{{ __('No subsidiaries for this organization.') }}</p>
                                @endforelse
                            </div>
                        </details>
                        @if ($organization->status === 'active')
                            <form class="super-admin-org-manage-form" method="post" action="{{ route('organizations.switch') }}">
                                @csrf
                                <input type="hidden" name="organization_id" value="{{ $organization->id }}">
                                <button class="super-admin-org-manage-button" type="submit">{{ __('Manage workspace') }}</button>
                            </form>
                        @else
                            <span class="super-admin-org-manage-unavailable">{{ __('Inactive') }}</span>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="super-admin-org-pagination">
                <span class="super-admin-org-pagination-summary">
                    {{ __('Showing :first–:last of :total organizations', [
                        'first' => number_format($organizations->firstItem()),
                        'last' => number_format($organizations->lastItem()),
                        'total' => number_format($organizations->total()),
                    ]) }}
                </span>
                @if ($organizations->lastPage() > 1)
                    <nav class="super-admin-org-pagination-controls" aria-label="{{ __('Organization pages') }}">
                        @if ($organizations->onFirstPage())
                            <span class="is-disabled" aria-disabled="true">{{ __('Previous') }}</span>
                        @else
                            <a href="{{ $organizations->previousPageUrl() }}">{{ __('Previous') }}</a>
                        @endif
                        @for ($page = max(1, $organizations->currentPage() - 2); $page <= min($organizations->lastPage(), $organizations->currentPage() + 2); $page++)
                            @if ($page === $organizations->currentPage())
                                <span class="is-current" aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $organizations->url($page) }}" aria-label="{{ __('Page :page', ['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        @endfor
                        @if ($organizations->hasMorePages())
                            <a href="{{ $organizations->nextPageUrl() }}">{{ __('Next') }}</a>
                        @else
                            <span class="is-disabled" aria-disabled="true">{{ __('Next') }}</span>
                        @endif
                    </nav>
                @endif
            </div>
        @endif
    </section>

    <section class="super-admin-quick-links" aria-label="{{ __('Platform management shortcuts') }}">
        <a href="{{ route('syazna.organizations.index') }}">
            <span class="super-admin-shortcut-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none"><path d="M4 20V5l8-2 8 2v15M2 20h20M8 8h1m6 0h1M8 12h1m6 0h1m-6 8v-4h4v4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span><strong>{{ __('Organizations') }}</strong><small>{{ __('Manage organization settings and status') }}</small></span>
            <span class="super-admin-shortcut-arrow" aria-hidden="true">&rarr;</span>
        </a>
        <a href="{{ route('syazna.super-admin.index') }}">
            <span class="super-admin-shortcut-icon" aria-hidden="true">#</span>
            <span><strong>{{ __('Reference code tools') }}</strong><small>{{ __('Backfill missing organization and subsidiary codes') }}</small></span>
            <span class="super-admin-shortcut-arrow" aria-hidden="true">&rarr;</span>
        </a>
        <a href="{{ route('maintenance.index') }}">
            <span class="super-admin-shortcut-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none"><path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z" stroke="currentColor" stroke-width="1.6"/><path d="m19.4 15 .1.1a1.8 1.8 0 1 1-2.5 2.5l-.1-.1a1.8 1.8 0 0 0-3 .9v.2a1.8 1.8 0 1 1-3.6 0v-.2a1.8 1.8 0 0 0-3-.9l-.1.1a1.8 1.8 0 1 1-2.5-2.5l.1-.1a1.8 1.8 0 0 0-.9-3h-.2a1.8 1.8 0 1 1 0-3.6h.2a1.8 1.8 0 0 0 .9-3l-.1-.1a1.8 1.8 0 1 1 2.5-2.5l.1.1a1.8 1.8 0 0 0 3-.9v-.2a1.8 1.8 0 1 1 3.6 0v.2a1.8 1.8 0 0 0 3 .9l.1-.1a1.8 1.8 0 1 1 2.5 2.5l-.1.1a1.8 1.8 0 0 0 .9 3h.2a1.8 1.8 0 1 1 0 3.6h-.2a1.8 1.8 0 0 0-.9 3Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>
            </span>
            <span><strong>{{ __('Maintenance settings') }}</strong><small>{{ __('Review system and organization maintenance') }}</small></span>
            <span class="super-admin-shortcut-arrow" aria-hidden="true">&rarr;</span>
        </a>
    </section>
</div>
@endsection
