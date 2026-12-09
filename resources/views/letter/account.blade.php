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
        <p>{{ __('Your identity and access are shared with the Syazna platform.') }}</p>
    </div>
</section>

<section class="account-card account-page-card">
    <span class="avatar avatar-large">{{ mb_strtoupper(mb_substr($identity['user']['name'], 0, 1)) }}</span>
    <div class="account-details">
        <strong>{{ $identity['user']['name'] }}</strong>
        <span>{{ auth()->user()->email }}</span>
    </div>
</section>

<section class="details-grid">
    <div class="detail-card"><span>{{ __('Organization') }}</span><strong>{{ $identity['organization']['name'] }}</strong></div>
    <div class="detail-card"><span>{{ __('Shared role') }}</span><strong>{{ $membershipRole ? __(str($membershipRole)->replace('_', ' ')->title()->toString()) : __('Super administrator') }}</strong></div>
    <div class="detail-card"><span>{{ __('Account status') }}</span><strong>{{ __('Active') }}</strong></div>
    <div class="detail-card"><span>{{ __('Sign-in') }}</span><strong>{{ __('Syazna email and password') }}</strong></div>
</section>
@endsection
