@extends('layouts.letter')

@section('content')
<section class="welcome-panel">
    <div class="welcome-copy">
        <span class="welcome-kicker"><span class="welcome-kicker-dot"></span>{{ __('YOUR LETTER WORKSPACE') }}</span>
        <h1>{{ __('Welcome, :name', ['name' => $identity['user']['name']]) }}</h1>
        <p>{{ __('Prepare and organize your organization’s letters with a shared workspace and consistent access.') }}</p>
        <a class="welcome-link" href="{{ route('templates.index') }}">
            {{ __('Browse templates') }}
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </a>
    </div>
    <div class="welcome-illustration" aria-hidden="true">
        <div class="illustration-sheet illustration-sheet-back"></div>
        <div class="illustration-sheet illustration-sheet-front">
            <span class="sheet-overline">SYAZNA LETTER</span>
            <span class="sheet-title-line"></span>
            <span class="sheet-line"></span>
            <span class="sheet-line sheet-line-short"></span>
            <span class="sheet-signature"></span>
        </div>
        <span class="illustration-sparkle sparkle-one">✦</span>
        <span class="illustration-sparkle sparkle-two">✦</span>
    </div>
</section>

@if ($templateCount === 0)
    <section class="empty-state page-empty-state dashboard-setup-state">
        <span class="empty-icon" aria-hidden="true">T</span>
        <h2>{{ __('Set up your letter workspace') }}</h2>
        @if ($activeLetterTypeCount === 0)
            <p>{{ __('There are no active letter types yet. Configure this organization\'s catalog before creating the first template.') }}</p>
            @can('letter.system.maintenance')
                <a class="action-button" href="{{ route('maintenance.index') }}">{{ __('Configure letter catalog') }}</a>
            @else
                <p>{{ __('Ask a Super Admin to configure this organization\'s letter catalog.') }}</p>
            @endcan
        @else
            <p>{{ __('The letter catalog is ready. Create and publish a template to get started.') }}</p>
            @can('create', App\Models\LetterTemplate::class)
                <a class="action-button" href="{{ route('templates.create') }}">{{ __('Create the first template') }}</a>
            @else
                <p>{{ __('Ask an administrator or HR member to create the first template.') }}</p>
            @endcan
        @endif
    </section>
@else
<section class="metrics-grid" aria-label="{{ __('Workspace at a glance') }}">
    <a class="metric-card" href="{{ route('templates.index') }}">
        <span class="metric-label">{{ __('All templates') }}</span>
        <strong>{{ number_format($templateCount) }}</strong>
        <span class="metric-meta">{{ __('In this organization') }}</span>
    </a>
    <a class="metric-card" href="{{ route('templates.index', ['status' => 'draft']) }}">
        <span class="metric-label">{{ __('Drafts') }}</span>
        <strong>{{ number_format($draftCount) }}</strong>
        <span class="metric-meta">{{ __('Waiting to be completed') }}</span>
    </a>
    <a class="metric-card" href="{{ route('templates.index', ['status' => 'published']) }}">
        <span class="metric-label">{{ __('Published') }}</span>
        <strong>{{ number_format($publishedCount) }}</strong>
        <span class="metric-meta">{{ __('Ready for your team') }}</span>
    </a>
    @can('letter.generated-letters.view')
        <a class="metric-card" href="{{ route('generated-letters.index') }}">
            <span class="metric-label">{{ __('Generated letters') }}</span>
            <strong>{{ number_format($generatedLetterCount) }}</strong>
            <span class="metric-meta">{{ __('Created from shared templates') }}</span>
        </a>
    @endcan
    <div class="metric-card">
        <span class="metric-label">{{ __('Active members') }}</span>
        <strong>{{ number_format($activeMemberCount) }}</strong>
        <span class="metric-meta">{{ __('Shared Syazna accounts') }}</span>
    </div>
</section>
@endif

<section class="overview-section" aria-labelledby="workspace-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('YOUR SPACE') }}</span>
            <h2 id="workspace-title">{{ __('Workspace overview') }}</h2>
        </div>
        <span class="section-note">{{ $identity['organization']['name'] }}</span>
    </div>

    <div class="workspace-cards">
        <a class="workspace-card" href="{{ route('templates.index') }}">
            <span class="card-icon card-icon-blue" aria-hidden="true">T</span>
            <strong>{{ __('Letter templates') }}</strong>
            <span class="card-description">{{ __('Browse the templates available to your organization.') }}</span>
            <span class="card-arrow" aria-hidden="true">→</span>
        </a>
        @can('letter.generated-letters.view')
            <a class="workspace-card" href="{{ route('generated-letters.index') }}">
                <span class="card-icon card-icon-blue" aria-hidden="true">L</span>
                <strong>{{ __('Generated letters') }}</strong>
                <span class="card-description">{{ __('Review generated documents, recipients, and template versions.') }}</span>
                <span class="card-arrow" aria-hidden="true">→</span>
            </a>
        @endcan
        @can('letter.members.view')
            <a class="workspace-card" href="{{ route('admin.members') }}">
                <span class="card-icon card-icon-green" aria-hidden="true">M</span>
                <strong>{{ __('Organization members') }}</strong>
                <span class="card-description">{{ __('View the shared Syazna membership directory.') }}</span>
                <span class="card-arrow" aria-hidden="true">→</span>
            </a>
        @endcan
        @can('letter.departments.manage')
            <a class="workspace-card" href="{{ route('admin.departments.index') }}">
                <span class="card-icon card-icon-green" aria-hidden="true">D</span>
                <strong>{{ __('Departments') }}</strong>
                <span class="card-description">{{ __('Manage organization and subsidiary departments.') }}</span>
                <span class="card-arrow" aria-hidden="true">→</span>
            </a>
        @endcan
        @can('letter.organization.settings.manage')
            <a class="workspace-card" href="{{ route('syazna.organizations.index') }}">
                <span class="card-icon card-icon-purple" aria-hidden="true">O</span>
                <strong>{{ __('Organizations') }}</strong>
                <span class="card-description">{{ __('Manage organizations and subsidiaries.') }}</span>
                <span class="card-arrow" aria-hidden="true">→</span>
            </a>
        @endcan
        <a class="workspace-card" href="{{ route('account') }}">
            <span class="card-icon card-icon-purple" aria-hidden="true">U</span>
            <strong>{{ __('Your account') }}</strong>
            <span class="card-description">{{ __('Review your shared account and organization role.') }}</span>
            <span class="card-arrow" aria-hidden="true">→</span>
        </a>
    </div>
</section>

<footer class="dashboard-footer">
    <span>SYAZNA LETTER</span>
    <span>{{ __('A focused place for thoughtful documents.') }}</span>
</footer>
@endsection
