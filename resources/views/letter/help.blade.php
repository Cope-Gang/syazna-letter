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

<section class="help-card">
    <span class="help-icon" aria-hidden="true">?</span>
    <h2>{{ __('Need access or a role change?') }}</h2>
    <p>{{ __('Contact your organization’s Syazna administrator. Your account, membership, and role are managed centrally and shared across Syazna applications.') }}</p>
    <a class="text-action" href="{{ route('account') }}">{{ __('Review your account') }}</a>
</section>
@endsection
