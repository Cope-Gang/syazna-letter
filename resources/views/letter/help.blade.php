@extends('layouts.letter')

@section('title', __('Help & support'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('SYAZNA') }}</span>
        <h1>{{ __('Help & support') }}</h1>
        <p>{{ __('Get help with access to your organization’s Letter workspace.') }}</p>
    </div>
</section>

<div class="help-page-grid">
    <section class="help-card">
        <span class="help-icon" aria-hidden="true">?</span>
        <h2>{{ __('Need access or a role change?') }}</h2>
        <p>{{ __('Contact your organization’s Syazna administrator. Your account, membership, and role are managed centrally and shared across Syazna applications.') }}</p>

        <h3>{{ __('Try these steps first') }}</h3>
        <ol class="help-steps">
            <li>
                <strong>{{ __('Check the selected organization') }}</strong>
                <span>{{ __('Use the organization switcher to confirm you are working in the right workspace.') }}</span>
            </li>
            <li>
                <strong>{{ __('Review your account details') }}</strong>
                <span>{{ __('Your account page shows your current organization, shared role, and account status.') }}</span>
            </li>
            <li>
                <strong>{{ __('Ask your Syazna administrator') }}</strong>
                <span>{{ __('If access or a role is missing, your organization administrator can review your membership and permissions.') }}</span>
            </li>
        </ol>

        <a class="secondary-button" href="{{ route('account') }}">{{ __('Review your account') }}</a>
    </section>

    <aside class="help-quick-links" aria-labelledby="help-quick-links-title">
        <h2 id="help-quick-links-title">{{ __('Common tasks') }}</h2>
        <p>{{ __('Jump directly to a workspace area.') }}</p>
        <nav aria-label="{{ __('Common tasks') }}">
            <a href="{{ route('letter-requests.index') }}">
                <strong>{{ __('Create a letter') }}</strong>
                <span>{{ __('Choose an available template and prepare a letter.') }}</span>
            </a>
            @can('viewAny', \App\Models\LetterTemplate::class)
                <a href="{{ route('templates.index') }}">
                    <strong>{{ __('Templates') }}</strong>
                    <span>{{ __('Browse the templates available in this workspace.') }}</span>
                </a>
            @endcan
            @can('letter.generated-letters.view')
                <a href="{{ route('generated-letters.index') }}">
                    <strong>{{ __('Generated letters') }}</strong>
                    <span>{{ __('Find and download previously generated documents.') }}</span>
                </a>
            @endcan
        </nav>
    </aside>
</div>

<section class="help-card workspace-guide" id="workspace-guide" aria-labelledby="workspace-guide-title">
    <h2 id="workspace-guide-title">{{ __('How your workspace works') }}</h2>
    <ol class="help-steps">
        <li id="creating-letters">
            <strong>{{ __('Create a letter from a published template') }}</strong>
            <span>{{ __('Choose an available template, complete its fields, and generate the document. Your recent letters stay on the dashboard for quick access.') }}</span>
        </li>
        <li id="template-workflow">
            <strong>{{ __('Prepare and publish templates') }}</strong>
            <span>{{ __('Authorized template managers can create a draft, preview it, and publish it when it is ready for the organization.') }}</span>
        </li>
        <li id="generated-letter-workflow">
            <strong>{{ __('Return to generated letters') }}</strong>
            <span>{{ __('Open a recent letter to view a PDF or download its stored document. The generated letters page provides the full list when your role allows it.') }}</span>
        </li>
    </ol>
</section>
@endsection
