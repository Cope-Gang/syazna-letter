@extends('layouts.letter')

@section('title', __('My account'))

@section('content')
@php
    $membershipRole = $identity['membership']['role'] ?? null;
@endphp
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('SYAZNA') }}</span>
        <h1>{{ __('My account') }}</h1>
        <p>{{ __('Review the Syazna identity you use to sign in and your access to the selected workspace.') }}</p>
    </div>
</section>

<section class="account-guidance" aria-label="{{ __('Account overview') }}">
    <span class="account-guidance-icon" aria-hidden="true">i</span>
    <div>
        <strong>{{ __('Account overview') }}</strong>
        <p>{{ __('This page shows your shared Syazna profile and selected workspace access. These details are read-only here.') }}</p>
    </div>
</section>

<section class="account-card account-page-card">
    <span class="avatar avatar-large">{{ mb_strtoupper(mb_substr($identity['user']['name'], 0, 1)) }}</span>
    <div class="account-details">
        <strong>{{ $identity['user']['name'] }}</strong>
        <span>{{ auth()->user()->email }}</span>
    </div>
</section>

<section class="details-grid account-page-details-grid">
    <div class="detail-card"><span>{{ __('Organization') }}</span><strong>{{ $identity['organization']['name'] }}</strong></div>
    <div class="detail-card"><span>{{ __('Shared role') }}</span><strong>{{ $membershipRole ? __(str($membershipRole)->replace('_', ' ')->title()->toString()) : __('Super administrator') }}</strong></div>
    <div class="detail-card"><span>{{ __('Account status') }}</span><strong>{{ __('Active') }}</strong></div>
    <div class="detail-card"><span>{{ __('Sign-in') }}</span><strong>{{ __('Syazna email and password') }}</strong></div>
</section>

<section class="account-qa-section" aria-labelledby="account-qa-title">
    <div class="account-qa-heading">
        <h2 id="account-qa-title">{{ __('Account questions') }}</h2>
        <p>{{ __('Quick answers about your identity, workspace access, and preferences.') }}</p>
    </div>

    <div class="account-qa-list">
        <details class="account-qa-item">
            <summary>{{ __('Why do my organization and role depend on the selected workspace?') }}</summary>
            <div class="account-qa-answer">
                <p>{{ __('These details reflect the workspace currently selected. Use the organization switcher in the top bar to view another workspace; your role and permissions may differ between organizations.') }}</p>
            </div>
        </details>

        <details class="account-qa-item">
            <summary>{{ __('Can I change my name, email, or password here?') }}</summary>
            <div class="account-qa-answer">
                <p>{{ __('No. This page is read-only. For account or sign-in changes, contact your organization\'s Syazna administrator. For workspace access or role questions, visit') }} <a class="text-action" href="{{ route('help') }}">{{ __('Help & support') }}</a>.</p>
            </div>
        </details>

        <details class="account-qa-item">
            <summary>{{ __('Where can I change my language or theme?') }}</summary>
            <div class="account-qa-answer">
                <p>{{ __('Open the profile menu in the sidebar and use its Language and Theme controls.') }}</p>
            </div>
        </details>
    </div>
</section>
@endsection
