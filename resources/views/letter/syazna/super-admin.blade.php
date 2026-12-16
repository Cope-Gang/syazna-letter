@extends('layouts.letter')

@section('title', __('Super admin'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('SYAZNA') }}</span>
        <h1>{{ __('Super admin') }}</h1>
        <p>{{ __('Manage website-wide Syazna Letter operations.') }}</p>
    </div>
</section>

<section class="data-card">
    <div class="data-card-toolbar">
        <strong>{{ __('Reference code backfill') }}</strong>
    </div>
    <div class="empty-state">
        <p>{{ __('Assign codes to organizations and subsidiaries that do not have a stored reference code. Existing codes will not be changed.') }}</p>
        <form method="post" action="{{ route('syazna.super-admin.reference-codes.backfill') }}">
            @csrf
            <button class="action-button" type="submit">{{ __('Backfill missing reference codes') }}</button>
        </form>
    </div>
</section>
@endsection
