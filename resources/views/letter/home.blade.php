@extends('layouts.letter')

@section('content')
<section class="welcome-panel">
    <div class="welcome-copy">
        <span class="welcome-kicker"><span class="welcome-kicker-dot"></span>{{ __('YOUR LETTER WORKSPACE') }}</span>
        <h1>{{ __('Welcome, :name', ['name' => $identity['user']['name']]) }}</h1>
        <p>{{ __('Prepare and organize your organization’s letters with a shared workspace and consistent access.') }}</p>
        <div class="welcome-actions">
            @if ($publishedCount > 0)
                <a class="welcome-link welcome-link-primary" href="{{ route('letter-requests.index') }}">{{ __('Create a letter') }}</a>
            @endif
            @can('viewAny', App\Models\LetterTemplate::class)
                @can('letter.templates.manage')
                    <a class="welcome-link" href="{{ route('templates.index') }}">{{ __('Manage templates') }}</a>
                @else
                    <a class="welcome-link" href="{{ route('templates.index') }}">{{ __('Browse templates') }}</a>
                @endcan
            @endcan
            @can('create', App\Models\LetterTemplate::class)
                @cannot('viewAny', App\Models\LetterTemplate::class)
                    <a class="welcome-link" href="{{ route('templates.create') }}">{{ __('Create a template') }}</a>
                @endcannot
            @endcan
        </div>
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

@if ($maintenanceModeEnabled)
    <aside class="dashboard-notice dashboard-notice-warning" role="status">
        <div>
            <strong>{{ __('Maintenance mode is active') }}</strong>
            <p>{{ __('Members without maintenance access may be unable to use this workspace while maintenance is active.') }}</p>
        </div>
        @can('letter.system.maintenance')
            <a class="text-action" href="{{ route('maintenance.index') }}">{{ __('Review maintenance settings') }}</a>
        @endcan
    </aside>
@endif

@if ($templateCount > 0 && $activeLetterTypeCount === 0)
    <aside class="dashboard-notice dashboard-notice-warning" role="status">
        <div>
            <strong>{{ __('Letter creation is unavailable') }}</strong>
            <p>{{ __('There are no active letter types. Configure the organization catalog before templates can be used.') }}</p>
        </div>
        @can('letter.system.maintenance')
            <a class="text-action" href="{{ route('maintenance.index') }}">{{ __('Configure letter catalog') }}</a>
        @else
            <span>{{ __('Ask a Super Admin to configure the letter catalog.') }}</span>
        @endcan
    </aside>
@elseif ($templateCount > 0 && $publishedCount === 0)
    <aside class="dashboard-notice dashboard-notice-warning" role="status">
        <div>
            <strong>{{ __('Letter creation is unavailable') }}</strong>
            <p>{{ __('There are no published templates available. Publish a template before creating a letter.') }}</p>
        </div>
        @can('viewAny', App\Models\LetterTemplate::class)
            <a class="text-action" href="{{ route('templates.index') }}">{{ __('Review templates') }}</a>
        @else
            <span>{{ __('Ask an administrator or HR member to publish a template.') }}</span>
        @endcan
    </aside>
@endif

@if ($canViewTemplates)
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
            <a class="text-action dashboard-context-link" href="{{ route('help') }}#template-workflow">{{ __('How templates work') }}</a>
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
            @if ($canViewGeneratedLetters)
                <a class="metric-card" href="{{ route('generated-letters.index') }}">
                    <span class="metric-label">{{ __('Generated letters') }}</span>
                    <strong>{{ number_format($generatedLetterCount) }}</strong>
                    <span class="metric-meta">{{ __('Created from shared templates') }}</span>
                </a>
            @endif
            <div class="metric-card">
                <span class="metric-label">{{ __('Active members') }}</span>
                <strong>{{ number_format($activeMemberCount) }}</strong>
                <span class="metric-meta">{{ __('Shared Syazna accounts') }}</span>
            </div>
        </section>
    @endif
@endif

<section class="dashboard-section" aria-labelledby="recent-letters-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('RECENT WORK') }}</span>
            <h2 id="recent-letters-title">{{ __('Recent letters') }}</h2>
        </div>
        <div class="section-links">
            <a class="text-action" href="{{ route('help') }}#generated-letter-workflow">{{ __('How generated letters work') }}</a>
            @if ($canViewGeneratedLetters)
                <a class="text-action" href="{{ route('generated-letters.index') }}">{{ __('View all') }}</a>
            @endif
        </div>
    </div>
    <div class="recent-letters data-card">
        @if ($recentLetters->isEmpty())
            <div class="empty-state page-empty-state">
                <h2>{{ __('No generated letters yet') }}</h2>
                <p>{{ __('Generated letters will appear here after you create one. You can return to this list to view or download recent documents.') }}</p>
                @if ($publishedCount > 0)
                    <a class="text-action" href="{{ route('letter-requests.index') }}">{{ __('Create a letter') }}</a>
                @elseif ($canViewTemplates)
                    <a class="text-action" href="{{ route('templates.index') }}">{{ __('Review templates') }}</a>
                @else
                    <a class="text-action" href="{{ route('letter-requests.index') }}">{{ __('Check available templates') }}</a>
                @endif
            </div>
        @else
            <div class="recent-letters-list">
                @foreach ($recentLetters as $letter)
                    <article class="recent-letter">
                        <div class="recent-letter-details">
                            <strong>{{ $letter->recipient_name_snapshot ?: __('Unspecified recipient') }}</strong>
                            <span>{{ $letter->template_title }}</span>
                            <small>{{ \Illuminate\Support\Carbon::parse($letter->generated_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</small>
                        </div>
                        <div class="recent-letter-actions">
                            @if ($letter->rendered_document_path)
                                @if ($letter->output_format === 'pdf')
                                    <a class="text-action" href="{{ route('generated-letters.preview', $letter->id) }}" target="_blank" rel="noopener">{{ __('View') }}</a>
                                @endif
                                <a class="text-action" href="{{ route('generated-letters.download', $letter->id) }}"
                                    data-file-operation-link
                                    data-file-operation-title="{{ __('Downloading generated file') }}"
                                    data-file-operation-message="{{ __('Preparing download…') }}">{{ __('Download') }}</a>
                            @else
                                <span>{{ __('Not stored') }}</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>

<section class="overview-section" aria-labelledby="workspace-title">
    <div class="section-heading">
        <div>
            <span class="eyebrow">{{ __('YOUR SPACE') }}</span>
            <h2 id="workspace-title">{{ __('Workspace overview') }}</h2>
        </div>
        <div class="section-links">
            <span class="section-note">{{ $identity['organization']['name'] }}</span>
            <a class="text-action" href="{{ route('help') }}#workspace-guide">{{ __('How this workspace works') }}</a>
        </div>
    </div>

    <div class="workspace-cards">
        @can('viewAny', App\Models\LetterTemplate::class)
            <a class="workspace-card" href="{{ route('templates.index') }}">
                <span class="card-icon card-icon-blue" aria-hidden="true">T</span>
                <strong>{{ __('Letter templates') }}</strong>
                <span class="card-description">{{ __('Browse the templates available to your organization.') }}</span>
                <span class="card-arrow" aria-hidden="true">→</span>
            </a>
        @endcan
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
