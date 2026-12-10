@extends('layouts.letter')

@section('title', __('Letter catalog needs setup'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('TEMPLATES') }}</span>
        <h1>{{ __('Letter catalog needs setup') }}</h1>
        <p>{{ __('A template needs an active letter type. Configure this organization\'s catalog before creating one.') }}</p>
    </div>
</section>

<section class="empty-state page-empty-state">
    <span class="empty-icon" aria-hidden="true">T</span>
    <h2>{{ __('No active letter types') }}</h2>
    <p>{{ __('A Super Admin must add and activate at least one category and letter type in Maintenance.') }}</p>
    @can('letter.system.maintenance')
        <a class="action-button" href="{{ route('maintenance.index', ['drawer' => 'create-category']) }}">{{ __('Open Maintenance') }}</a>
    @endcan
</section>
@endsection
