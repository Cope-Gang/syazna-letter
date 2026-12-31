@extends('layouts.letter')

@section('title', __('Create letter: :template', ['template' => $letterTemplate->title]))

@section('content')
<section class="page-heading">
    <div>
        <span class="eyebrow">{{ __('CREATE LETTER') }}</span>
        <h1>{{ $letterTemplate->title }}</h1>
        <p>{{ $letterTemplate->description ?: __('Complete the fields to generate your letter.') }}</p>
    </div>
    <a class="secondary-button" href="{{ route('letter-requests.index') }}">{{ __('Back to templates') }}</a>
</section>

<form
    class="form-card workspace-form letter-request-form"
    method="post"
    action="{{ route('letter-requests.store', $letterTemplate->id) }}"
    data-file-operation-form
    data-file-operation-title="{{ __('Generating PDF') }}"
    data-file-operation-message="{{ __('Generating your letter…') }}"
    data-live-letter-preview
    data-letter-preview-locale="{{ app()->getLocale() }}"
    data-reference-preview-value="{{ app()->getLocale() === 'ms' ? 'Ruj. Kami: ' : 'Our Ref.: ' }}{{ __('Assigned when generated') }}"
    @if ($recipientDataFields !== [])
        data-recipient-data-url="{{ route('letter-requests.recipient-data', $letterTemplate->id) }}"
        data-template-version-id="{{ $version->id }}"
    @endif
>
    @csrf
    <input type="hidden" name="template_version_id" value="{{ $version->id }}">
    <div class="letter-request-layout">
        <div class="letter-request-form-column">
            <div class="letter-request-section-heading">
                <span class="eyebrow">{{ __('CREATE LETTER') }}</span>
                <h2>{{ __('Letter details') }}</h2>
                <p>{{ __('Complete the fields and see your letter update in the preview.') }}</p>
            </div>
            <div class="form-field">
                <label for="letter-sub-organization">{{ __('Letter scope') }}</label>
                <select class="form-input" id="letter-sub-organization" name="sub_organization_id" required>
                    @if ($letterTemplate->scope !== 'sub_organization')
                        <option value="organization" @selected(old('sub_organization_id', $defaultSubOrganizationId) === 'organization')>{{ $identity['organization']['name'] }}</option>
                    @endif
                    @if ($letterTemplate->scope === 'all' || $letterTemplate->scope === 'sub_organization')
                        @foreach ($subOrganizations as $subOrganization)
                            <option value="{{ $subOrganization->id }}" @selected(old('sub_organization_id', $defaultSubOrganizationId) === $subOrganization->id)>
                                {{ $subOrganization->name }}
                            </option>
                        @endforeach
                    @endif
                </select>
                @error('sub_organization_id') <p class="field-error" role="alert">{{ $message }}</p> @enderror
            </div>
            @if ($recipientDataFields !== [])
                <p class="form-hint letter-request-member-hint">{{ __('Available member details are filled from the selected recipient. Editable fields can be completed when profile data is missing.') }}</p>
                <p class="field-error" role="alert" data-recipient-data-feedback hidden></p>
            @endif
            <div class="letter-request-fields">
                @foreach ($fields as $field)
                    <div class="form-field letter-request-field @if ($field['type'] === 'textarea') letter-request-field-wide @endif">
                        <label for="field-{{ $field['key'] }}">{{ $field['label'] }} @if ($field['required']) <span aria-hidden="true">*</span> @endif</label>
                        @if ($field['key'] === 'recipient_name')
                            <select class="form-input" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" @required($field['required'])>
                                <option value="">{{ __('Select a recipient') }}</option>
                                @foreach ($recipients as $recipient)
                                    <option value="{{ $recipient->membership_id }}" data-preview-name="{{ $recipient->name }}" @selected(old('field_values.'.$field['key']) === $recipient->membership_id)>{{ $recipient->name }} — {{ $recipient->email }}</option>
                                @endforeach
                            </select>
                            @if ($recipients->isEmpty())
                                <p class="field-hint">{{ __('There are no active organization members to select as a recipient.') }}</p>
                            @endif
                        @elseif (isset($memberDataFields[$field['key']]) && $field['type'] === 'textarea')
                            <textarea class="form-input form-textarea" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" rows="4" maxlength="5000" readonly @required($field['required']) data-member-data-field="{{ $field['key'] }}"></textarea>
                        @elseif (isset($memberDataFields[$field['key']]))
                            <input class="form-input" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" type="{{ $field['type'] }}" value="" @if (str_starts_with($field['key'], 'address_line_')) maxlength="255" @elseif ($field['key'] === 'phone_number') maxlength="30" @endif readonly @required($field['required']) data-member-data-field="{{ $field['key'] }}">
                        @elseif (isset($recipientDataFields[$field['key']]))
                            <input class="form-input" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" type="{{ $field['type'] }}" value="{{ old('field_values.'.$field['key']) }}" @if ($field['type'] === 'text') maxlength="255" @endif @required($field['required']) data-member-data-field="{{ $field['key'] }}" data-recipient-data-fallback>
                        @elseif ($field['type'] === 'textarea')
                            <textarea class="form-input form-textarea" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" rows="4" maxlength="5000" @required($field['required'])>{{ old('field_values.'.$field['key']) }}</textarea>
                        @else
                            <input class="form-input" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" type="{{ $field['type'] }}" value="{{ old('field_values.'.$field['key']) }}" @if ($field['type'] === 'text') maxlength="255" @endif @required($field['required'])>
                        @endif
                        @error('field_values.'.$field['key']) <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
            @error('field_values') <p class="field-error" role="alert">{{ $message }}</p> @enderror
            <div class="form-note">
                <strong>{{ __('Ready to generate') }}</strong>
                <span>{{ __('Submitting creates a PDF from this published template and downloads it immediately.') }}</span>
            </div>
            <div class="form-actions">
                <a class="secondary-button" href="{{ route('letter-requests.index') }}">{{ __('Cancel') }}</a>
                <button class="action-button" type="submit">{{ __('Generate letter (PDF)') }}</button>
            </div>
        </div>
        <aside class="letter-request-preview-card" aria-labelledby="letter-request-preview-title">
            <div class="letter-request-preview-heading">
                <div>
                    <span class="eyebrow">{{ __('Live preview') }}</span>
                    <h2 id="letter-request-preview-title">{{ __('Letter preview') }}</h2>
                </div>
                <span data-letter-preview-page-count>{{ __('1 A4 page') }}</span>
            </div>
            <div class="letter-request-preview-stage" data-letter-preview-stage aria-busy="true">
                <div class="preview-loading-skeleton" data-letter-preview-skeleton role="status">
                    <span class="sr-only">{{ __('Preparing letter preview') }}</span>
                    <div class="preview-skeleton-sheet" aria-hidden="true">
                        <i></i><i></i><i></i><i></i><i></i><i></i>
                        <div></div>
                    </div>
                </div>
                <div class="template-paper-pages letter-request-preview-pages" data-letter-preview-pages>
                    <template data-letter-preview-page-template>
                        <article class="template-paper letter-request-preview-paper" data-letter-preview-page aria-label="{{ __('Letter preview, page :page', ['page' => 1]) }}">
                            <header class="template-paper-header letter-request-preview-header" data-letter-preview-section="header"></header>
                            <main class="template-paper-body letter-request-preview-body" data-letter-preview-section="body"></main>
                            <footer class="template-paper-footer letter-request-preview-footer" data-letter-preview-section="footer"></footer>
                        </article>
                    </template>
                </div>
            </div>
            <p class="letter-request-preview-note">{{ __('Preview updates as you complete the fields. Final PDF formatting may vary slightly.') }}</p>
            @foreach (['header', 'body', 'footer'] as $section)
                <template data-letter-preview-source="{{ $section }}">{!! $previewSections[$section] !!}</template>
            @endforeach
        </aside>
    </div>
</form>
@endsection
