@extends('layouts.letter')

@section('title', __('Create template'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('TEMPLATES') }}</span>
        <h1>{{ __('Create a template') }}</h1>
        <p>{{ __('Build a reusable letter for :organization.', ['organization' => $identity['organization']['name']]) }}</p>
    </div>
    <a class="secondary-button" href="{{ route('templates.index') }}">{{ __('Back to templates') }}</a>
</section>

@include('letter.templates._builder', [
    'formAction' => route('templates.store'),
    'formMethod' => 'POST',
    'template' => null,
    'fieldsJson' => old('fields_json', '[{"key":"recipient_name","label":"Recipient name","type":"text","required":true}]'),
    'headerHtml' => old('header_html', ''),
    'bodyHtml' => old('body_html', ''),
    'footerHtml' => old('footer_html', ''),
])

<div class="form-note template-draft-note">
    <strong>{{ __('Draft only') }}</strong>
    <span>{{ __('Review the content and publish the template before members can request a letter from it.') }}</span>
</div>
@endsection
