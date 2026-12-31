<form class="template-builder-form" method="post" action="{{ $formAction }}" data-template-builder
    data-upload-chunk-url="{{ route('templates.uploads.chunks', ['uploadId' => 'UPLOAD_ID', 'chunkIndex' => 'CHUNK_INDEX', 'chunkCount' => 'CHUNK_COUNT']) }}"
    data-upload-delete-url="{{ route('templates.uploads.destroy', ['uploadId' => 'UPLOAD_ID']) }}">
    @csrf
    @if ($formMethod !== 'POST')
        @method($formMethod)
    @endif
    @php
        $storedTemplateScope = $template->scope ?? 'organization';
        $defaultTemplateScope = $storedTemplateScope === 'sub_organization'
            ? ($template->sub_organization_id ?? 'organization')
            : $storedTemplateScope;
        if ($defaultTemplateScope === 'all') {
            $defaultTemplateScope = 'organization';
        }
        $selectedTemplateScope = old('scope', $defaultTemplateScope);
        $templateScopeOptions = ['organization', ...$subOrganizations->pluck('id')->all()];
        if (! in_array($selectedTemplateScope, $templateScopeOptions, true)) {
            $selectedTemplateScope = $defaultTemplateScope;
        }
    @endphp
    <section class="template-details-card" aria-labelledby="template-details-title">
        <div class="template-details-heading">
            <div>
                <span class="eyebrow">{{ __('TEMPLATE DETAILS') }}</span>
                <h2 id="template-details-title">{{ __('Set up this template') }}</h2>
            </div>
            <span class="template-details-organization">{{ $identity['organization']['name'] }}</span>
        </div>
        <div class="template-details-grid">
            <div class="form-field template-detail-name">
                <label for="template-title">{{ __('Template name') }}</label>
                <input class="form-input" id="template-title" name="title" value="{{ old('title', $template->title ?? '') }}" maxlength="200" required autofocus>
                @error('title') <p class="field-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="form-field">
                <label for="template-scope">{{ __('Template scope') }}</label>
                <select class="form-input" id="template-scope" name="scope" required>
                    <option value="organization" @selected($selectedTemplateScope === 'organization')>{{ $identity['organization']['name'] }}</option>
                    @foreach ($subOrganizations as $subOrganization)
                        <option value="{{ $subOrganization->id }}" @selected($selectedTemplateScope === $subOrganization->id)>
                            {{ $subOrganization->name }}{{ $subOrganization->status === 'active' ? '' : ' ('.__('Inactive').')' }}
                        </option>
                    @endforeach
                </select>
                @error('scope') <p class="field-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="form-field">
                <label for="template-letter-type">{{ __('Letter type') }}</label>
                <select class="form-input" id="template-letter-type" name="letter_type_id" required>
                    <option value="">{{ __('Choose a letter type') }}</option>
                    @foreach ($letterTypes->groupBy('category_name') as $categoryName => $categoryTypes)
                        <optgroup label="{{ __($categoryName) }}">
                            @foreach ($categoryTypes as $letterType)
                                <option value="{{ $letterType->id }}" @selected(old('letter_type_id', $template->letter_type_id ?? '') === $letterType->id)>{{ $letterType->name }}{{ $letterType->is_active && $letterType->category_is_active ? '' : ' ('.__('Inactive').')' }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @error('letter_type_id') <p class="field-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="form-field">
                <label for="template-tag">{{ __('Tag') }} <span class="form-label-note">{{ __('Optional') }}</span></label>
                <div class="template-tag-combobox" data-template-tag-combobox>
                    <input class="form-input"
                        id="template-tag"
                        name="tag"
                        value="{{ old('tag', $template->tag ?? '') }}"
                        maxlength="80"
                        placeholder="{{ __('Choose an existing tag or type a new one') }}"
                        autocomplete="off"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-expanded="false"
                        aria-controls="template-tag-options"
                        data-template-tag-input>
                    <button class="template-tag-toggle" type="button" aria-label="{{ __('Show organization tags') }}" aria-expanded="false" aria-controls="template-tag-options" data-template-tag-toggle @disabled($tags->isEmpty())>
                        <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m3.5 6 4.5 4 4.5-4" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>
                    </button>
                    <div class="template-tag-options" id="template-tag-options" role="listbox" aria-label="{{ __('Organization tags') }}" data-template-tag-options hidden>
                    @foreach ($tags as $tag)
                            <button class="template-tag-option" id="template-tag-option-{{ $loop->index }}" type="button" role="option" aria-selected="false" data-template-tag-option data-tag-value="{{ $tag }}">{{ $tag }}</button>
                    @endforeach
                    </div>
                </div>
                @error('tag') <p class="field-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="form-field template-detail-description">
                <label for="template-description">{{ __('Description') }} <span class="form-label-note">{{ __('Optional') }}</span></label>
                <textarea class="form-input form-textarea" id="template-description" name="description" rows="2" maxlength="2000" placeholder="{{ __('When should this letter be used?') }}">{{ old('description', $template->description ?? '') }}</textarea>
                @error('description') <p class="field-error" role="alert">{{ $message }}</p> @enderror
            </div>
        </div>
    </section>

    @error('fields_json') <p class="field-error template-builder-error" role="alert">{{ $message }}</p> @enderror
    @error('header_html') <p class="field-error template-builder-error" role="alert">{{ $message }}</p> @enderror
    @error('body_html') <p class="field-error template-builder-error" role="alert">{{ $message }}</p> @enderror
    @error('footer_html') <p class="field-error template-builder-error" role="alert">{{ $message }}</p> @enderror

    @php($memberDataFieldLabels = [
        'employee_no' => 'Employee number',
        'job_title' => 'Job title',
        'department' => 'Department',
        'probation_end_date' => 'Probation end date',
        'join_date' => 'Join date',
        'gender' => 'Gender',
        'marital_status' => 'Marital status',
        'home_address' => 'Home address',
        'address_line_1' => 'Address line 1',
        'address_line_2' => 'Address line 2',
        'address_line_3' => 'Address line 3',
        'last_working_date' => 'Last working date',
        'phone_number' => 'Phone number',
        'identification_number' => 'Identification number',
    ])

    <div class="template-builder-grid">
        <section class="template-editor-card" aria-label="{{ __('Template builder') }}" aria-busy="true">
            <div class="template-editor-skeleton" data-template-editor-skeleton role="status">
                <span class="sr-only">{{ __('Loading template editor') }}</span>
                <div class="template-editor-skeleton-tabs" aria-hidden="true">
                    <i></i><i></i><i></i><i></i><i></i>
                </div>
                <div class="template-editor-skeleton-panel" aria-hidden="true">
                    <i class="template-editor-skeleton-line"></i>
                    <div class="template-editor-skeleton-controls"><i></i><i></i><i></i><i></i></div>
                    <i class="template-editor-skeleton-line"></i>
                    <i class="template-editor-skeleton-line template-editor-skeleton-line-short"></i>
                    <div class="template-editor-skeleton-workspace"></div>
                </div>
            </div>
            <div class="template-builder-tabs" role="tablist" aria-label="{{ __('Template sections') }}">
                <button class="template-builder-tab" id="template-tab-fields" type="button" role="tab" aria-selected="false" aria-controls="template-panel-fields" data-template-tab="fields">{{ __('Request fields') }}</button>
                <button class="template-builder-tab" id="template-tab-header" type="button" role="tab" aria-selected="false" aria-controls="template-panel-header" data-template-tab="header">{{ __('Header') }}</button>
                <button class="template-builder-tab is-active" id="template-tab-body" type="button" role="tab" aria-selected="true" aria-controls="template-panel-body" data-template-tab="body">{{ __('Letter body') }}</button>
                <button class="template-builder-tab" id="template-tab-footer" type="button" role="tab" aria-selected="false" aria-controls="template-panel-footer" data-template-tab="footer">{{ __('Footer') }}</button>
                <button class="template-builder-tab" id="template-tab-letterhead" type="button" role="tab" aria-selected="false" aria-controls="template-panel-letterhead" data-template-tab="letterhead">{{ __('Header & footer images') }}</button>
            </div>

            <section class="template-builder-panel template-fields-panel" id="template-panel-fields" role="tabpanel" aria-labelledby="template-tab-fields" data-template-panel="fields" hidden>
                <div class="template-panel-heading">
                    <div>
                        <h3>{{ __('Request fields') }}</h3>
                        <p>{{ __('These fields become fillable values such as') }} <code>&#123;&#123;recipient_name&#125;&#125;</code>.</p>
                    </div>
                    <button class="secondary-button" type="button" data-add-template-field>{{ __('Add field') }}</button>
                </div>
                <div class="template-member-field-add">
                    <label class="sr-only" for="template-member-data-field">{{ __('Choose a member data field') }}</label>
                    <select class="form-input" id="template-member-data-field" data-member-data-field-select>
                        <option value="">{{ __('Choose a member data field') }}</option>
                        @foreach ($memberDataFieldLabels as $key => $label)
                            <option value="{{ $key }}">{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="template-field-list-heading" aria-hidden="true">
                    <span class="template-field-label-heading">{{ __('Field label') }}</span>
                    <span class="template-field-key-heading">{{ __('Placeholder key') }}</span>
                    <span class="template-field-type-heading">{{ __('Input type') }}</span>
                    <span class="template-field-required-heading">{{ __('Required') }}</span>
                </div>
                <div class="template-field-list" data-template-field-list></div>
                <p class="form-hint">{{ __('Add only the details the requester needs to provide. Use unique lowercase keys.') }}</p>
                <p class="form-hint">{{ __('Member data fields are filled from the selected recipient. Address lines may be blank.') }}</p>
                <p class="form-hint">{{ __('Add a required Recipient name field only when the template needs a recipient. Member data and reference numbers require it.') }}</p>
                <textarea id="template-builder-fields-json" name="fields_json" hidden>{{ $fieldsJson }}</textarea>
            </section>

            <section class="template-builder-panel template-letterhead-panel" id="template-panel-letterhead" role="tabpanel" aria-labelledby="template-tab-letterhead" data-template-panel="letterhead" data-letterhead-panel hidden>
                <div class="template-panel-heading">
                    <div>
                        <h3>{{ __('Header & footer images') }}</h3>
                        <p>{{ __('Compose each image on an A4-width transparent canvas. Saved artwork is trimmed to its placed content, and header and footer space is calculated independently.') }}</p>
                    </div>
                </div>
                <div class="template-letterhead-slots" role="tablist" aria-label="{{ __('Choose header or footer artwork') }}">
                    <button class="template-letterhead-slot is-active" type="button" role="tab" tabindex="0" aria-selected="true" aria-controls="template-letterhead-canvas-panel" data-letterhead-slot="header">{{ __('Header image') }}</button>
                    <button class="template-letterhead-slot" type="button" role="tab" tabindex="-1" aria-selected="false" aria-controls="template-letterhead-canvas-panel" data-letterhead-slot="footer">{{ __('Footer image') }}</button>
                </div>
                <div id="template-letterhead-canvas-panel" class="template-letterhead-workspace" role="tabpanel">
                    <div class="template-letterhead-controls">
                        <label class="secondary-button template-letterhead-upload" for="template-letterhead-image-input">{{ __('Upload images') }}</label>
                        <input class="visually-hidden" id="template-letterhead-image-input" type="file" accept="image/*" multiple data-letterhead-image-input>
                        <label class="template-letterhead-height">
                            {{ __('Canvas height') }}
                            <span><input type="range" min="5" max="42" step="1" value="27" data-letterhead-height><output data-letterhead-height-output>27 mm</output></span>
                        </label>
                        <div class="template-letterhead-layer-controls" data-letterhead-layer-controls hidden>
                            <label>
                                {{ __('Selected image width') }}
                                <span><input type="range" min="5" max="100" step="1" value="25" data-letterhead-layer-width><output data-letterhead-layer-width-output>25%</output></span>
                            </label>
                            <button class="text-action" type="button" data-letterhead-center="horizontal">{{ __('Center horizontally') }}</button>
                            <button class="text-action" type="button" data-letterhead-center="vertical">{{ __('Center vertically') }}</button>
                            <button class="text-action" type="button" data-letterhead-remove>{{ __('Remove selected image') }}</button>
                        </div>
                    </div>
                    <div class="template-letterhead-canvas-wrap">
                        <canvas class="template-letterhead-canvas" width="2480" height="319" aria-label="{{ __('Transparent A4-width artwork canvas. Drag images to position them.') }}" data-letterhead-canvas></canvas>
                    </div>
                    <div class="template-letterhead-layer-panel">
                        <div>
                            <h4>{{ __('Layers') }}</h4>
                            <p>{{ __('Select a layer to edit it. Drag layers to change their stacking order.') }}</p>
                        </div>
                        <div class="template-letterhead-layer-list" aria-live="polite" data-letterhead-layer-list></div>
                    </div>
                    <p class="template-letterhead-dimensions" data-letterhead-dimensions>{{ __('Canvas: 2480 × 319 px · 210 × 27 mm · transparent background') }}</p>
                </div>
            </section>

            @php($templateSectionHtml = ['header' => $headerHtml, 'body' => $bodyHtml, 'footer' => $footerHtml])
            @php($defaultFontSizes = ['header' => '10pt', 'body' => '11pt', 'footer' => '10pt'])
            @foreach (['header' => 'Header', 'body' => 'Letter body', 'footer' => 'Footer'] as $section => $label)
                <section class="template-builder-panel" id="template-panel-{{ $section }}" role="tabpanel" aria-labelledby="template-tab-{{ $section }}" data-template-panel="{{ $section }}" @if ($section !== 'body') hidden @endif>
                    <div class="template-panel-heading">
                        <div>
                            <h3>{{ $label }}</h3>
                            <p>
                                @if ($section === 'header')
                                    {{ __('Optional letterhead text. Add and compose images in the Header & footer images tab.') }}
                                @elseif ($section === 'footer')
                                    {{ __('Optional contact details or signature. Add and compose images in the Header & footer images tab.') }}
                                @else
                                    {{ __('Compose the letter and insert request fields where needed.') }}
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="template-editor-toolbar" role="toolbar" aria-label="{{ __(':section formatting', ['section' => __($label)]) }}">
                        <button type="button" class="template-tool-button" data-template-format="bold" aria-label="{{ __('Bold') }}" title="{{ __('Bold') }}"><strong>B</strong></button>
                        <button type="button" class="template-tool-button" data-template-format="italic" aria-label="{{ __('Italic') }}" title="{{ __('Italic') }}"><em>I</em></button>
                        <button type="button" class="template-tool-button" data-template-format="underline" aria-label="{{ __('Underline') }}" title="{{ __('Underline') }}"><u>U</u></button>
                        <span class="template-toolbar-divider" aria-hidden="true"></span>
                        <button type="button" class="template-tool-button" data-template-align="left" aria-label="{{ __('Align left') }}" title="{{ __('Align left') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h14M3 8h9M3 12h14M3 16h9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-align="center" aria-label="{{ __('Align center') }}" title="{{ __('Align center') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h14M5 8h10M3 12h14M5 16h10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-align="right" aria-label="{{ __('Align right') }}" title="{{ __('Align right') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h14M8 8h9M3 12h14M8 16h9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-align="justify" aria-label="{{ __('Justify text') }}" title="{{ __('Justify text') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h14M3 8h14M3 12h14M3 16h14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-format="insertUnorderedList" aria-label="{{ __('Bulleted list') }}" title="{{ __('Bulleted list') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><circle cx="4" cy="5" r="1" fill="currentColor"/><circle cx="4" cy="10" r="1" fill="currentColor"/><circle cx="4" cy="15" r="1" fill="currentColor"/><path d="M8 5h9M8 10h9M8 15h9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-format="insertOrderedList" aria-label="{{ __('Numbered list') }}" title="{{ __('Numbered list') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M3 4.5h2v2M3 6.5h2M3 10h2v2M3 12h2M3 15.5h2v2H3m5-13h9M8 10h9M8 16h9" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-continue-numbering aria-label="{{ __('Continue numbering') }}" title="{{ __('Continue numbering') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h2v3H3m0 4h2v3H3m5-8h8M8 12h5m0-4 4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-format="outdent" aria-label="{{ __('Decrease indentation') }}" title="{{ __('Decrease indentation') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M9 4h8M9 8h8M9 12h8M9 16h8M6 7l-3 3 3 3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        <button type="button" class="template-tool-button" data-template-format="indent" aria-label="{{ __('Increase indentation') }}" title="{{ __('Increase indentation') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M9 4h8M9 8h8M9 12h8M9 16h8M3 7l3 3-3 3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        <span class="template-toolbar-divider" aria-hidden="true"></span>
                        <label class="template-font-control">
                            {{ __('Font') }}
                            <select class="template-font-select template-font-family-select"
                                data-template-font-family="{{ $section }}"
                                aria-label="{{ __(':section font family', ['section' => __($label)]) }}">
                                @foreach (['Times New Roman', 'Arial', 'Calibri', 'Georgia', 'Courier New', 'Verdana'] as $family)
                                    <option value="{{ $family }}" @selected($family === 'Times New Roman')>{{ $family }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="template-font-control">
                            {{ __('Size') }}
                            <select class="template-font-select template-font-size-select"
                                data-template-font-size="{{ $section }}"
                                aria-label="{{ __(':section font size', ['section' => __($label)]) }}">
                                @foreach (['8pt', '9pt', '10pt', '11pt', '12pt', '14pt', '16pt', '18pt', '20pt', '24pt', '28pt', '32pt', '36pt'] as $size)
                                    <option value="{{ $size }}" @selected($size === $defaultFontSizes[$section])>{{ $size }}</option>
                                @endforeach
                            </select>
                        </label>
                        <span class="template-toolbar-divider" aria-hidden="true"></span>
                        <button type="button" class="secondary-button template-image-button" data-insert-space-between aria-label="{{ __('Insert left/right row') }}" title="{{ __('Insert left/right row') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M3 4h5v12H3zM12 4h5v12h-5zM4.5 7h2M4.5 10h2M4.5 13h2M13.5 7h2M13.5 10h2M13.5 13h2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        @if ($section === 'body')
                            <button type="button" class="secondary-button template-image-button" data-insert-template-table aria-label="{{ __('Insert table') }}" title="{{ __('Insert table') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><rect x="3" y="4" width="14" height="12" rx="1" stroke="currentColor" stroke-width="1.5"/><path d="M3 8h14M3 12h14M8 4v12M13 4v12" stroke="currentColor" stroke-width="1.3"/></svg></button>
                            <span class="template-table-actions" role="group" aria-label="{{ __('Edit selected table') }}" hidden>
                                <button class="template-tool-button template-table-action" type="button" data-template-table-action="add-row" aria-label="{{ __('Add row') }}" title="{{ __('Add row') }}" disabled>+ {{ __('Row') }}</button>
                                <button class="template-tool-button template-table-action" type="button" data-template-table-action="remove-row" aria-label="{{ __('Remove row') }}" title="{{ __('Remove row') }}" disabled>− {{ __('Row') }}</button>
                                <button class="template-tool-button template-table-action" type="button" data-template-table-action="add-column" aria-label="{{ __('Add column') }}" title="{{ __('Add column') }}" disabled>+ {{ __('Column') }}</button>
                                <button class="template-tool-button template-table-action" type="button" data-template-table-action="remove-column" aria-label="{{ __('Remove column') }}" title="{{ __('Remove column') }}" disabled>− {{ __('Column') }}</button>
                            </span>
                            <button type="button" class="secondary-button template-image-button" data-insert-template-image aria-label="{{ __('Insert image') }}" title="{{ __('Insert image') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><rect x="2.5" y="3.5" width="15" height="13" rx="1.5" stroke="currentColor" stroke-width="1.5"/><circle cx="7" cy="8" r="1.5" stroke="currentColor" stroke-width="1.3"/><path d="m4 14 4-4 3 3 2-2 3 3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                        @endif
                        <select class="template-placeholder-select" aria-label="{{ __('Choose a field to insert or add') }}"
                            data-template-placeholder-select data-member-data-field-select>
                            <option value="">{{ __('Choose a field…') }}</option>
                            <optgroup label="{{ __('Add member data') }}">
                                @foreach ($memberDataFieldLabels as $key => $memberDataFieldLabel)
                                    <option value="member:{{ $key }}">{{ __($memberDataFieldLabel) }}</option>
                                @endforeach
                            </optgroup>
                            <optgroup label="{{ __('Request fields') }}" data-request-field-options></optgroup>
                            <optgroup label="{{ __('System values') }}">
                                <option value="system:reference_number">{{ __('Reference number') }} · {{ __('automatic') }}</option>
                            </optgroup>
                        </select>
                        <button type="button" class="template-tool-button" data-insert-template-placeholder aria-label="{{ __('Insert') }}" title="{{ __('Insert') }}"><svg class="template-tool-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M10 4v12M4 10h12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
                    </div>
                    <div class="template-rich-editor"
                        contenteditable="true"
                        role="textbox"
                        aria-multiline="true"
                        aria-label="{{ __(':section editor', ['section' => __($label)]) }}"
                        data-template-editor="{{ $section }}"
                        data-placeholder="{{ __('Type :section text, format it, or insert an image.', ['section' => strtolower(__($label))]) }}"></div>
                    <textarea name="{{ $section }}_html" data-template-source="{{ $section }}" hidden>{{ $templateSectionHtml[$section] }}</textarea>
                    <div class="template-editor-footer">
                        @if ($section === 'body')
                            <label class="template-image-width-control">
                                {{ __('Selected image width') }}
                                <input type="range" min="10" max="100" step="5" value="100" data-template-image-width disabled>
                            </label>
                            <output data-template-image-width-output>{{ __('Select an image to resize') }}</output>
                            <button class="text-action" type="button" data-remove-template-image disabled>{{ __('Remove image') }}</button>
                        @endif
                        <span data-template-editor-count>{{ __('0 images · text formatting is preserved') }}</span>
                    </div>
                </section>
            @endforeach

            <input class="visually-hidden" type="file" accept="image/png,image/jpeg" data-template-image-input>
            <p class="template-builder-feedback" role="status" aria-live="polite" data-template-feedback></p>
            <div class="template-builder-actions">
                <a class="secondary-button" href="{{ route('templates.index') }}">{{ __('Cancel') }}</a>
                <button class="action-button" type="submit">{{ $formMethod === 'POST' ? __('Save draft') : __('Save changes') }}</button>
            </div>
        </section>

        <aside class="template-preview-card" aria-labelledby="template-preview-title">
            <div class="template-preview-heading">
                <div>
                    <span class="eyebrow">{{ __('Live preview') }}</span>
                    <h2 id="template-preview-title">{{ __('Letter layout') }}</h2>
                </div>
                <span class="template-preview-status">{{ __('Updates as you edit') }}</span>
            </div>
            <div class="template-paper-wrap" aria-busy="true">
                <div class="preview-loading-skeleton" data-template-preview-skeleton role="status">
                    <span class="sr-only">{{ __('Preparing letter preview') }}</span>
                    <div class="preview-skeleton-sheet" aria-hidden="true">
                        <i></i><i></i><i></i><i></i><i></i><i></i>
                        <div></div>
                    </div>
                </div>
                <div class="template-paper-pages" data-template-paper-pages>
                    <article class="template-paper" aria-label="{{ __('Letter preview, page :page', ['page' => 1]) }}" data-template-paper-page>
                        <header class="template-paper-header" data-template-paper-section="header"></header>
                        <main class="template-paper-body" data-template-paper-section="body"></main>
                        <footer class="template-paper-footer" data-template-paper-section="footer"></footer>
                    </article>
                </div>
            </div>
            <p class="template-preview-note"><span data-template-page-count>{{ __('1 A4 page') }}</span>. {{ __('Header and footer repeat on every page.') }}</p>
        </aside>
    </div>
</form>

<dialog class="template-table-dialog" data-template-table-dialog aria-labelledby="template-table-dialog-title" aria-describedby="template-table-dialog-description">
    <div class="template-table-dialog-content">
        <h2 id="template-table-dialog-title">{{ __('Insert table') }}</h2>
        <p id="template-table-dialog-description">{{ __('Choose the starting number of rows and columns. You can change the table later.') }}</p>
        <div class="template-table-dialog-fields">
            <label>
                {{ __('Rows') }}
                <input class="form-input" type="number" min="1" max="50" step="1" value="3" required data-template-table-rows>
            </label>
            <label>
                {{ __('Columns') }}
                <input class="form-input" type="number" min="1" max="20" step="1" value="2" required data-template-table-columns>
            </label>
        </div>
        <div class="form-actions">
            <button class="secondary-button" type="button" data-template-table-cancel>{{ __('Cancel') }}</button>
            <button class="action-button" type="button" data-template-table-create>{{ __('Create table') }}</button>
        </div>
    </div>
</dialog>

<div class="template-save-overlay" data-template-save-overlay hidden role="dialog" aria-modal="true"
    aria-labelledby="template-save-title" aria-describedby="template-save-description" tabindex="-1">
    <div class="template-save-dialog">
        <h2 id="template-save-title">{{ __('Saving template') }}</h2>
        <p id="template-save-description">{{ __('Please wait while your template and artwork are saved.') }}</p>
        <progress class="template-save-progress" data-template-save-progress max="100" value="0"
            aria-label="{{ __('Save progress') }}"></progress>
        <div class="template-save-status">
            <p data-template-save-status role="status" aria-live="polite" aria-atomic="true">{{ __('Preparing template…') }}</p>
            <span data-template-save-percent>0%</span>
        </div>
    </div>
</div>
