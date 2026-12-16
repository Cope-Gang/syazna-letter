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
@endsection
