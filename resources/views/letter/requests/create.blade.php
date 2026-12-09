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

<form class="form-card workspace-form" method="post" action="{{ route('letter-requests.store', $letterTemplate->id) }}">
    @csrf
    <input type="hidden" name="template_version_id" value="{{ $version->id }}">
    @foreach ($fields as $field)
        <div class="form-field">
            <label for="field-{{ $field['key'] }}">{{ $field['label'] }} @if ($field['required']) <span aria-hidden="true">*</span> @endif</label>
            @if ($field['key'] === 'recipient_name')
                <select class="form-input" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" required>
                    <option value="">{{ __('Select a recipient') }}</option>
                    @foreach ($recipients as $recipient)
                        <option value="{{ $recipient->membership_id }}" @selected(old('field_values.'.$field['key']) === $recipient->membership_id)>{{ $recipient->name }} — {{ $recipient->email }}</option>
                    @endforeach
                </select>
                @if ($recipients->isEmpty())
                    <p class="field-hint">{{ __('There are no active organization members to select as a recipient.') }}</p>
                @endif
            @elseif ($field['type'] === 'textarea')
                <textarea class="form-input form-textarea" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" rows="4" maxlength="5000" @required($field['required'])>{{ old('field_values.'.$field['key']) }}</textarea>
            @else
                <input class="form-input" id="field-{{ $field['key'] }}" name="field_values[{{ $field['key'] }}]" type="{{ $field['type'] }}" value="{{ old('field_values.'.$field['key']) }}" @if ($field['type'] === 'text') maxlength="255" @endif @required($field['required'])>
            @endif
            @error('field_values.'.$field['key']) <p class="field-error" role="alert">{{ $message }}</p> @enderror
        </div>
    @endforeach
    @error('field_values') <p class="field-error" role="alert">{{ $message }}</p> @enderror
    <div class="form-note">
        <strong>{{ __('Ready to generate') }}</strong>
        <span>{{ __('Submitting creates a PDF from this published template and downloads it immediately.') }}</span>
    </div>
    <div class="form-actions">
        <a class="secondary-button" href="{{ route('letter-requests.index') }}">{{ __('Cancel') }}</a>
        <button class="action-button" type="submit">{{ __('Generate letter (PDF)') }}</button>
    </div>
</form>
@endsection
