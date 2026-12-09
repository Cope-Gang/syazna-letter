@extends('layouts.letter')

@section('title', __('Edit template'))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('TEMPLATES') }}</span>
        <h1>{{ __('Edit :template', ['template' => $template->title]) }}</h1>
        <p>{{ __('Version :version · :status', ['version' => $version->version_no, 'status' => __(str($version->status)->title()->toString())]) }}</p>
    </div>
    <a class="secondary-button" href="{{ route('templates.index') }}">{{ __('Back to templates') }}</a>
</section>

@include('letter.templates._builder', [
    'formAction' => route('templates.update', $template->id),
    'formMethod' => 'PUT',
    'template' => $template,
    'fieldsJson' => old('fields_json', $fieldsJson),
    'headerHtml' => old('header_html', $version->header_html),
    'bodyHtml' => old('body_html', $version->body_html),
    'footerHtml' => old('footer_html', $version->footer_html),
])

<div class="form-note template-draft-note">
    <strong>{{ __('Version :version', ['version' => $version->version_no]) }}</strong>
    <span>{{ __('Published versions stay unchanged. Saving changes to a published version creates a new draft version.') }}</span>
</div>

@if ($version->status === 'draft')
    <form class="form-actions template-publish-actions" method="post" action="{{ route('templates.publish', $template->id) }}">
        @csrf
        <button class="secondary-button" type="submit">{{ __('Publish template') }}</button>
    </form>
@endif
@endsection
