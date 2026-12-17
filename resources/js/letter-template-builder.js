import { paginateContentNodes } from './letter-content-pagination.js';

const allowedEditorTags = new Set([
    'p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li',
    'h1', 'h2', 'h3', 'h4', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
    'blockquote', 'hr', 'sub', 'sup', 'img',
]);

const orderedListMarkerAttributes = [
    { attribute: 'data-letter-marker-bold', isStyled: (style) => Number.parseInt(style.fontWeight, 10) >= 600 },
    { attribute: 'data-letter-marker-italic', isStyled: (style) => style.fontStyle !== 'normal' },
    { attribute: 'data-letter-marker-underline', isStyled: (style) => style.textDecorationLine.split(/\s+/).includes('underline') },
];
const dangerousEditorTags = new Set(['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form']);
const imageDataPattern = /^data:(image\/(?:png|jpeg|webp));base64,([A-Za-z0-9+/]+={0,2})$/;
const maxImageBytes = 5_000_000;
const maxTemplateContentBytes = 7_000_000;
const uploadChunkBytes = 2_600;
const fieldTypes = ['text', 'textarea', 'date', 'number', 'tel'];
const memberDataFields = [
    { key: 'employee_no', label: 'Employee number', type: 'text' },
    { key: 'job_title', label: 'Job title', type: 'text' },
    { key: 'department', label: 'Department', type: 'text' },
    { key: 'probation_end_date', label: 'Probation end date', type: 'date' },
    { key: 'join_date', label: 'Join date', type: 'date' },
    { key: 'gender', label: 'Gender', type: 'text' },
    { key: 'marital_status', label: 'Marital status', type: 'text' },
    { key: 'home_address', label: 'Home address', type: 'textarea' },
    { key: 'address_line_1', label: 'Address line 1', type: 'text', required: false },
    { key: 'address_line_2', label: 'Address line 2', type: 'text', required: false },
    { key: 'address_line_3', label: 'Address line 3', type: 'text', required: false },
    { key: 'last_working_date', label: 'Last working date', type: 'date' },
    { key: 'phone_number', label: 'Phone number', type: 'tel' },
    { key: 'identification_number', label: 'Identification number', type: 'text' },
];
const memberDataFieldByKey = new Map(memberDataFields.map((field) => [field.key, field]));
const editorFontFamilies = ['Times New Roman', 'Arial', 'Calibri', 'Georgia', 'Courier New', 'Verdana'];
const editorFontSizes = ['8pt', '9pt', '10pt', '11pt', '12pt', '14pt', '16pt', '18pt', '20pt', '24pt', '28pt', '32pt', '36pt'];
const defaultSectionFontSizes = { header: '10pt', body: '11pt', footer: '10pt' };
const letterText = (key, replacements = {}) => {
    let text = window.letterStrings?.[key] ?? key;
    Object.entries(replacements).forEach(([name, value]) => {
        text = text.replaceAll(`:${name}`, String(value));
    });

    return text;
};
const parseListNumber = (value) => /^[1-9]\d{0,5}$/.test(value ?? '') ? Number(value) : null;
const listMarkerPattern = /^[1-9]\d{0,5}(?:\.[1-9]\d{0,5}){0,31}$/;

const escapeHtml = (value) => String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

const isSafeLineHeight = (value) => {
    if (['1', '1.15', '1.5', '2'].includes(value)) {
        return true;
    }

    const points = value.match(/^(\d+(?:\.\d+)?)pt$/);
    return points !== null && Number(points[1]) >= 6 && Number(points[1]) <= 100;
};

const safeEditorStyle = (style, allowFontSize = false) => {
    const declarations = [];
    style.split(';').forEach((declaration) => {
        const separator = declaration.indexOf(':');
        if (separator < 0) {
            return;
        }

        const property = declaration.slice(0, separator).trim().toLowerCase();
        const value = declaration.slice(separator + 1).trim().toLowerCase();
        const valid = property === 'text-align'
            ? ['left', 'center', 'right', 'justify'].includes(value)
            : property === 'line-height'
                ? isSafeLineHeight(value)
                : property === 'font-weight'
                    ? /^(?:normal|bold|bolder|lighter|[1-9]00)$/.test(value)
                    : property === 'font-style'
                        ? ['normal', 'italic', 'oblique'].includes(value)
                        : property === 'text-decoration' || property === 'text-decoration-line'
                            ? value.split(/\s+/).every((decoration) => ['none', 'underline', 'overline', 'line-through'].includes(decoration))
                            : property === 'font-family'
                                ? editorFontFamilies.some((family) => family.toLowerCase() === value.replace(/^['"]|['"]$/g, ''))
                                : allowFontSize && property === 'font-size'
                                    ? /^(?:[1-6]?\d(?:\.\d+)?)(?:pt|px|em|%)$/.test(value)
                                    : ['width', 'max-width'].includes(property)
                                        ? /^(?:100|[1-9]?\d)(?:\.\d+)?%$|^(?:[1-9]\d{0,2}|1[01]\d{2}|1200)px$|^auto$/.test(value)
                                        : property === 'height'
                                            ? /^(?:[1-9]\d{0,2}|1[0-5]\d{2}|1600)px$|^auto$/.test(value)
                                            : false;

        if (valid) {
            declarations.push(`${property}:${value}`);
        }
    });

    return declarations.join(';');
};

const stripInlineFontSizes = (root) => {
    root.querySelectorAll('[style]').forEach((element) => {
        if (!(element instanceof HTMLElement) || !element.style.fontSize) {
            return;
        }

        element.style.removeProperty('font-size');
        if ((element.getAttribute('style') ?? '').trim() === '') {
            element.removeAttribute('style');
        }
    });
};

const sanitizeEditorHtml = (html, options = {}) => {
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    const sectionWrapper = options.preserveSectionFontSize === true
        && parsed.body.children.length === 1
        && parsed.body.firstElementChild instanceof HTMLDivElement
        ? parsed.body.firstElementChild
        : null;
    let imageCount = 0;

    const copyNode = (node, insideLayoutTable = false, allowFontSize = false) => {
        if (node.nodeType === Node.TEXT_NODE) {
            return document.createTextNode(node.textContent ?? '');
        }

        if (!(node instanceof Element)) {
            return null;
        }

        const tag = node.tagName.toLowerCase();
        if (dangerousEditorTags.has(tag)) {
            return null;
        }

        const tableClass = tag === 'table'
            ? ['letter-details-table', 'letter-space-between'].find((className) => node.classList.contains(className))
            : null;
        const isLayoutTable = tableClass !== undefined && tableClass !== null;
        const preserveLayoutTable = insideLayoutTable || isLayoutTable;
        const children = [...node.childNodes]
            .map((child) => copyNode(child, preserveLayoutTable, false))
            .filter((child) => child !== null);

        if (!allowedEditorTags.has(tag)) {
            const fragment = document.createDocumentFragment();
            children.forEach((child) => fragment.append(child));
            return fragment;
        }

        const element = document.createElement(tag);
        if (tag === 'li') {
            orderedListMarkerAttributes.forEach(({ attribute }) => {
                if (node.getAttribute(attribute) === 'true') {
                    element.setAttribute(attribute, 'true');
                }
            });
            const listNumber = node.getAttribute('data-letter-list-number') ?? '';
            if (listMarkerPattern.test(listNumber)) {
                element.setAttribute('data-letter-list-number', listNumber);
            }
            if (node.getAttribute('data-letter-list-container') === 'true') {
                element.setAttribute('data-letter-list-container', 'true');
            }
        }
        if (tag === 'ol') {
            const start = node.getAttribute('start') ?? '';
            if (parseListNumber(start) !== null) {
                element.setAttribute('start', start);
            }
        }
        if (isLayoutTable) {
            element.classList.add(tableClass);
            element.style.width = '100%';
            element.style.tableLayout = 'fixed';
            element.style.borderCollapse = 'collapse';
        }
        if (tag === 'table' && node.classList.contains('letter-template-table')) {
            element.classList.add('letter-template-table');
            element.style.width = '100%';
            element.style.tableLayout = 'fixed';
            element.style.borderCollapse = 'collapse';
        }
        if (tag === 'img') {
            const source = node.getAttribute('src') ?? '';
            if (!imageDataPattern.test(source)
                || source.length > 4 * Math.ceil(maxImageBytes / 3) + 32
                || imageCount >= 2) {
                return null;
            }
            imageCount += 1;
            element.setAttribute('src', source);
            const alt = node.getAttribute('alt') ?? '';
            if (alt.length <= 200) {
                element.setAttribute('alt', alt);
            }
            const artworkSlot = node.getAttribute('data-template-artwork');
            if (['header', 'footer'].includes(artworkSlot ?? '')) {
                element.setAttribute('data-template-artwork', artworkSlot);
            }
        }

        const style = safeEditorStyle(node.getAttribute('style') ?? '', allowFontSize);
        if (style) {
            element.setAttribute('style', style);
        }

        const alignment = node.getAttribute('align')?.toLowerCase();
        if (['left', 'center', 'right', 'justify'].includes(alignment ?? '')
            && !element.style.textAlign) {
            element.style.textAlign = alignment;
        }

        if (insideLayoutTable && (tag === 'th' || tag === 'td')) {
            element.style.border = '0';
            element.style.padding = '0';
            element.style.verticalAlign = 'top';
            if (tag === 'th') {
                element.style.fontWeight = 'bold';
                element.style.textAlign = 'right';
                if (node.getAttribute('scope')?.toLowerCase() === 'row') {
                    element.setAttribute('scope', 'row');
                }
            }
        }

        children.forEach((child) => element.append(child));
        return element;
    };

    const container = document.createElement('div');
    [...parsed.body.childNodes]
        .map((child) => copyNode(child, false, sectionWrapper !== null && child === sectionWrapper))
        .filter((child) => child !== null)
        .forEach((child) => container.append(child));

    return container.innerHTML;
};

const parseTemplateFields = (json) => {
    try {
        const fields = JSON.parse(json);
        if (!Array.isArray(fields)) {
            throw new Error(letterText('Fields must be an array.'));
        }

        return fields.map((field) => {
            const value = field && typeof field === 'object' ? field : {};
            const key = String(value.key ?? '');
            const memberDataField = memberDataFieldByKey.get(key);
            return {
                key,
                label: String(value.label ?? ''),
                type: memberDataField?.type ?? (fieldTypes.includes(value.type) ? value.type : 'text'),
                required: memberDataField ? memberDataField.required !== false : value.required === true,
            };
        });
    } catch (error) {
        console.error('Unable to load template request fields.', error);
        return [];
    }
};

document.querySelectorAll('[data-template-builder]').forEach((form) => {
    const fieldsJson = form.querySelector('#template-builder-fields-json');
    const fieldList = form.querySelector('[data-template-field-list]');
    const feedback = form.querySelector('[data-template-feedback]');
    const tableDialog = document.querySelector('[data-template-table-dialog]');
    const tableRowsInput = tableDialog?.querySelector('[data-template-table-rows]');
    const tableColumnsInput = tableDialog?.querySelector('[data-template-table-columns]');
    const tableCreateButton = tableDialog?.querySelector('[data-template-table-create]');
    const tableCancelButton = tableDialog?.querySelector('[data-template-table-cancel]');
    const saveOverlay = document.querySelector('[data-template-save-overlay]');
    const saveProgress = saveOverlay?.querySelector('[data-template-save-progress]');
    const saveStatus = saveOverlay?.querySelector('[data-template-save-status]');
    const savePercent = saveOverlay?.querySelector('[data-template-save-percent]');
    const editorCard = form.querySelector('.template-editor-card');
    const editorSkeleton = form.querySelector('[data-template-editor-skeleton]');
    const paperPages = form.querySelector('[data-template-paper-pages]');
    const previewSkeleton = form.querySelector('[data-template-preview-skeleton]');
    const pageCount = form.querySelector('[data-template-page-count]');
    const editors = [...form.querySelectorAll('[data-template-editor]')];
    const fields = parseTemplateFields(fieldsJson?.value ?? '[]');
    const recipientNameField = fields.find((field) => field.key === 'recipient_name');
    if (recipientNameField) {
        recipientNameField.label ||= letterText('Recipient name');
        recipientNameField.type = 'text';
        recipientNameField.required = true;
    } else {
        fields.unshift({ key: 'recipient_name', label: letterText('Recipient name'), type: 'text', required: true });
    }
    let activeEditor = form.querySelector('[data-template-editor="body"]');
    let activeImage = null;
    let pendingImageEditor = null;
    let selectedTemplateTable = null;

    if (!(fieldsJson instanceof HTMLTextAreaElement) || !(fieldList instanceof HTMLElement)
        || !(feedback instanceof HTMLElement) || !(paperPages instanceof HTMLElement)
        || !(tableDialog instanceof HTMLDialogElement)
        || !(tableRowsInput instanceof HTMLInputElement)
        || !(tableColumnsInput instanceof HTMLInputElement)
        || !(tableCreateButton instanceof HTMLButtonElement)
        || !(tableCancelButton instanceof HTMLButtonElement)
        || !(editorCard instanceof HTMLElement) || !(editorSkeleton instanceof HTMLElement)
        || !(previewSkeleton instanceof HTMLElement)
        || !(pageCount instanceof HTMLElement)
        || !(saveOverlay instanceof HTMLElement) || !(saveProgress instanceof HTMLProgressElement)
        || !(saveStatus instanceof HTMLElement) || !(savePercent instanceof HTMLElement)) {
        console.error('Template builder is missing a required form control.');
        return;
    }
    if (saveOverlay.parentElement !== document.body) {
        document.body.append(saveOverlay);
    }
    const paperPageTemplate = paperPages.querySelector('[data-template-paper-page]');
    if (!(paperPageTemplate instanceof HTMLElement)) {
        console.error('Template builder is missing its A4 preview page.');
        return;
    }

    const tagCombobox = form.querySelector('[data-template-tag-combobox]');
    if (tagCombobox instanceof HTMLElement) {
        const tagInput = tagCombobox.querySelector('[data-template-tag-input]');
        const tagToggle = tagCombobox.querySelector('[data-template-tag-toggle]');
        const tagListbox = tagCombobox.querySelector('[data-template-tag-options]');
        const tagOptions = [...tagCombobox.querySelectorAll('[data-template-tag-option]')];

        if (tagInput instanceof HTMLInputElement && tagToggle instanceof HTMLButtonElement
            && tagListbox instanceof HTMLElement) {
            let activeOptionIndex = -1;

            const matchingTagOptions = () => tagOptions.filter((option) => !option.hidden);
            const closeTagOptions = () => {
                tagListbox.hidden = true;
                tagInput.setAttribute('aria-expanded', 'false');
                tagToggle.setAttribute('aria-expanded', 'false');
                tagInput.removeAttribute('aria-activedescendant');
                activeOptionIndex = -1;
                tagOptions.forEach((option) => option.classList.remove('is-active'));
            };
            const updateTagOptions = (open) => {
                const query = tagInput.value.trim().toLocaleLowerCase();
                activeOptionIndex = -1;
                tagInput.removeAttribute('aria-activedescendant');
                tagOptions.forEach((option) => {
                    option.classList.remove('is-active');
                    option.hidden = !option.textContent.trim().toLocaleLowerCase().includes(query);
                    option.setAttribute('aria-selected', String(option.dataset.tagValue === tagInput.value));
                });

                const isOpen = open && matchingTagOptions().length > 0;
                tagListbox.hidden = !isOpen;
                tagInput.setAttribute('aria-expanded', String(isOpen));
                tagToggle.setAttribute('aria-expanded', String(isOpen));
                if (!isOpen) {
                    tagInput.removeAttribute('aria-activedescendant');
                    activeOptionIndex = -1;
                    tagOptions.forEach((option) => option.classList.remove('is-active'));
                }
            };
            const setActiveTagOption = (index) => {
                const matching = matchingTagOptions();
                if (matching.length === 0) {
                    activeOptionIndex = -1;
                    tagInput.removeAttribute('aria-activedescendant');
                    return;
                }

                activeOptionIndex = (index + matching.length) % matching.length;
                matching.forEach((option, optionIndex) => {
                    const active = optionIndex === activeOptionIndex;
                    option.classList.toggle('is-active', active);
                    if (active) {
                        tagInput.setAttribute('aria-activedescendant', option.id);
                    }
                });
            };
            const chooseTagOption = (option) => {
                tagInput.value = option.dataset.tagValue ?? option.textContent.trim();
                updateTagOptions(false);
            };

            tagInput.addEventListener('focus', () => updateTagOptions(true));
            tagInput.addEventListener('input', () => {
                activeOptionIndex = -1;
                updateTagOptions(true);
            });
            tagInput.addEventListener('keydown', (event) => {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (tagListbox.hidden) {
                        updateTagOptions(true);
                    }
                    const matching = matchingTagOptions();
                    if (matching.length > 0) {
                        const direction = event.key === 'ArrowDown' ? 1 : -1;
                        const startingIndex = activeOptionIndex < 0
                            ? (direction === 1 ? -1 : 0)
                            : activeOptionIndex;
                        setActiveTagOption(startingIndex + direction);
                    }
                } else if (event.key === 'Enter' && !tagListbox.hidden && activeOptionIndex >= 0) {
                    event.preventDefault();
                    const option = matchingTagOptions()[activeOptionIndex];
                    if (option) {
                        chooseTagOption(option);
                    }
                } else if (event.key === 'Escape' && !tagListbox.hidden) {
                    event.preventDefault();
                    closeTagOptions();
                } else if (event.key === 'Tab') {
                    closeTagOptions();
                }
            });

            tagToggle.addEventListener('mousedown', (event) => event.preventDefault());
            tagToggle.addEventListener('click', () => {
                if (tagListbox.hidden) {
                    tagInput.focus();
                    updateTagOptions(true);
                } else {
                    closeTagOptions();
                }
            });
            tagOptions.forEach((option) => {
                option.addEventListener('mousedown', (event) => event.preventDefault());
                option.addEventListener('click', () => chooseTagOption(option));
            });
            document.addEventListener('click', (event) => {
                if (event.target instanceof Node && !tagCombobox.contains(event.target)) {
                    closeTagOptions();
                }
            });
        }
    }

    const setFeedback = (message, isError = false) => {
        feedback.textContent = message;
        feedback.classList.toggle('is-error', isError);
    };

    let saveLocked = false;
    let inertElements = [];
    const preventSaveNavigation = (event) => {
        if (!saveLocked) {
            return;
        }

        event.preventDefault();
        event.returnValue = '';
    };
    const blockSaveKeys = (event) => {
        if (!saveLocked) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
    };
    const updateSaveProgress = (value, message) => {
        const progress = Math.max(0, Math.min(100, Math.round(value)));
        saveProgress.value = progress;
        saveStatus.textContent = message;
        savePercent.textContent = `${progress}%`;
    };
    const lockPageForSave = () => {
        if (saveLocked) {
            return;
        }

        saveLocked = true;
        inertElements = [...document.body.children]
            .filter((element) => element !== saveOverlay)
            .map((element) => ({ element, wasInert: element.inert }));
        inertElements.forEach(({ element }) => { element.inert = true; });
        form.setAttribute('aria-busy', 'true');
        saveOverlay.hidden = false;
        saveOverlay.focus();
        document.addEventListener('keydown', blockSaveKeys, true);
        window.addEventListener('beforeunload', preventSaveNavigation);
    };
    const unlockPageAfterSave = () => {
        if (!saveLocked) {
            return;
        }

        saveLocked = false;
        document.removeEventListener('keydown', blockSaveKeys, true);
        window.removeEventListener('beforeunload', preventSaveNavigation);
        inertElements.forEach(({ element, wasInert }) => { element.inert = wasInert; });
        inertElements = [];
        form.removeAttribute('aria-busy');
        saveOverlay.hidden = true;
    };

    const getSectionControls = (editor) => {
        const panel = editor.closest('[data-template-panel]');
        return {
            panel,
            source: panel?.querySelector(`[data-template-source="${editor.dataset.templateEditor}"]`),
            imageCount: panel?.querySelector('[data-template-editor-count]'),
            width: panel?.querySelector('[data-template-image-width]'),
            widthOutput: panel?.querySelector('[data-template-image-width-output]'),
            removeImage: panel?.querySelector('[data-remove-template-image]'),
            fontFamily: panel?.querySelector('[data-template-font-family]'),
            fontSize: panel?.querySelector('[data-template-font-size]'),
        };
    };

    const sectionTypography = (editor) => {
        const controls = getSectionControls(editor);
        const section = editor.dataset.templateEditor;
        const family = controls.fontFamily instanceof HTMLSelectElement
            ? editorFontFamilies.find((fontFamily) => fontFamily === controls.fontFamily.value)
            : null;
        const size = controls.fontSize instanceof HTMLSelectElement
            && editorFontSizes.includes(controls.fontSize.value)
            ? controls.fontSize.value
            : null;

        return {
            family: family ?? 'Times New Roman',
            size: size ?? defaultSectionFontSizes[section] ?? '11pt',
        };
    };

    const serializeEditorSection = (editor) => {
        const html = sanitizeEditorHtml(editor.innerHTML);
        if (html.trim() === '') {
            return '';
        }

        const { family, size } = sectionTypography(editor);
        const lineHeightRatio = editor.dataset.templateEditor === 'body' ? 1.55 : 1.3;
        const lineHeight = `${(Number.parseFloat(size) * lineHeightRatio).toFixed(2).replace(/\.?0+$/, '')}pt`;
        return `<div style="font-family:${family};font-size:${size};line-height:${lineHeight}">${html}</div>`;
    };

    const applySectionTypography = (editor) => {
        const controls = getSectionControls(editor);
        const { family, size } = sectionTypography(editor);
        editor.style.fontFamily = family;
        editor.style.fontSize = size;
        editor.style.lineHeight = editor.dataset.templateEditor === 'body' ? '1.55' : '1.3';
        if (controls.fontFamily instanceof HTMLSelectElement) {
            controls.fontFamily.value = family;
        }
        if (controls.fontSize instanceof HTMLSelectElement) {
            controls.fontSize.value = size;
        }
    };

    const updateHiddenSection = (editor) => {
        const { source, imageCount } = getSectionControls(editor);
        if (source instanceof HTMLTextAreaElement) {
            source.value = serializeEditorSection(editor);
        }
        if (imageCount instanceof HTMLElement) {
            const count = editor.querySelectorAll('img').length;
            imageCount.textContent = `${count} ${letterText(count === 1 ? 'image · text formatting is preserved' : 'images · text formatting is preserved')}`;
        }
    };

    const createPaperPage = (headerHtml, footerHtml, pageNumber, pagesContainer) => {
        const page = paperPageTemplate.cloneNode(true);
        const header = page.querySelector('[data-template-paper-section="header"]');
        const body = page.querySelector('[data-template-paper-section="body"]');
        const footer = page.querySelector('[data-template-paper-section="footer"]');
        if (!(header instanceof HTMLElement) || !(body instanceof HTMLElement) || !(footer instanceof HTMLElement)) {
            console.error('A4 preview page is missing a content section.');
            return null;
        }

        page.setAttribute('aria-label', letterText('Letter preview, page :page', { page: pageNumber }));
        page.classList.toggle('has-header', headerHtml.trim() !== '');
        page.classList.toggle('has-footer', footerHtml.trim() !== '');
        page.classList.toggle('has-header-artwork', headerHtml.includes('data-template-artwork="header"'));
        page.classList.toggle('has-footer-artwork', footerHtml.includes('data-template-artwork="footer"'));
        header.innerHTML = headerHtml;
        body.replaceChildren();
        footer.innerHTML = footerHtml;
        pagesContainer.append(page);

        return { page, body };
    };

    const updatePaperPageLayout = (page) => {
        const header = page.querySelector('[data-template-paper-section="header"]');
        const footer = page.querySelector('[data-template-paper-section="footer"]');
        if (!(header instanceof HTMLElement) || !(footer instanceof HTMLElement)) {
            return;
        }

        const pageBounds = page.getBoundingClientRect();
        const baseSpace = pageBounds.height * 0.105;
        const headerBottomGap = pageBounds.height * 0.02;
        const footerTopGap = pageBounds.height * 0.018;
        const headerSpace = header.innerHTML.trim() === ''
            ? baseSpace
            : header.getBoundingClientRect().bottom - pageBounds.top + headerBottomGap;
        const footerSpace = footer.innerHTML.trim() === ''
            ? baseSpace
            : pageBounds.bottom - footer.getBoundingClientRect().top + footerTopGap;

        page.style.setProperty('--template-body-top', `${headerSpace}px`);
        page.style.setProperty('--template-body-bottom', `${footerSpace}px`);
    };

    const scalePreviewTypography = (container, scale) => {
        const elements = [container, ...container.querySelectorAll('[style]')];
        elements.forEach((element) => {
            if (!(element instanceof HTMLElement)) {
                return;
            }

            ['font-size', 'line-height'].forEach((property) => {
                const value = element.style.getPropertyValue(property);
                const match = /^(-?\d+(?:\.\d+)?)(pt|px)$/i.exec(value.trim());
                if (!match) {
                    return;
                }

                const scaledValue = Number((Number(match[1]) * scale).toFixed(4));
                element.style.setProperty(property, `${scaledValue}${match[2]}`);
            });
        });
    };

    const paperWrap = paperPages.closest('.template-paper-wrap');
    let previewRenderVersion = 0;
    let activePreviewStagingPages = null;

    const renderPaginatedPreview = async (headerHtml, bodyHtml, footerHtml) => {
        const renderVersion = ++previewRenderVersion;
        activePreviewStagingPages?.remove();

        if (!(paperWrap instanceof HTMLElement)) {
            console.error('Template preview is missing its scroll container.');
            return;
        }

        const stagingPages = paperPages.cloneNode(false);
        stagingPages.removeAttribute('data-template-paper-pages');
        stagingPages.setAttribute('aria-hidden', 'true');
        stagingPages.style.position = 'absolute';
        stagingPages.style.top = `${paperPages.offsetTop}px`;
        stagingPages.style.left = `${paperPages.offsetLeft}px`;
        stagingPages.style.width = `${paperPages.getBoundingClientRect().width}px`;
        stagingPages.style.height = `${paperPages.getBoundingClientRect().height}px`;
        stagingPages.style.maxWidth = 'none';
        stagingPages.style.margin = '0';
        stagingPages.style.alignContent = 'start';
        stagingPages.style.overflow = 'clip';
        stagingPages.style.visibility = 'hidden';
        stagingPages.style.pointerEvents = 'none';
        paperWrap.append(stagingPages);
        activePreviewStagingPages = stagingPages;

        const finishPreviewRender = () => {
            if (renderVersion !== previewRenderVersion) {
                return;
            }
            stagingPages.remove();
            activePreviewStagingPages = null;
            previewSkeleton.hidden = true;
            paperWrap.removeAttribute('aria-busy');
        };

        let pageNumber = 1;
        let currentPage = createPaperPage(headerHtml, footerHtml, pageNumber, stagingPages);
        if (!currentPage) {
            finishPreviewRender();
            return;
        }

        const pageWidth = currentPage.page.getBoundingClientRect().width;
        const previewScale = pageWidth > 0
            ? Math.min(1, pageWidth / (210 * 96 / 25.4))
            : 1;
        const currentHeader = currentPage.page.querySelector('[data-template-paper-section="header"]');
        const currentFooter = currentPage.page.querySelector('[data-template-paper-section="footer"]');
        if (currentHeader instanceof HTMLElement) {
            scalePreviewTypography(currentHeader, previewScale);
        }
        if (currentFooter instanceof HTMLElement) {
            scalePreviewTypography(currentFooter, previewScale);
        }

        try {
            await Promise.all([...currentPage.page.querySelectorAll('img')].map((image) => image.decode()));
        } catch (error) {
            if (renderVersion === previewRenderVersion) {
                console.error('Template preview artwork could not be decoded.', error);
                setFeedback(letterText('The image could not be read.'), true);
                finishPreviewRender();
            }

            return;
        }
        if (renderVersion !== previewRenderVersion) {
            return;
        }
        updatePaperPageLayout(currentPage.page);

        const createNextPage = () => {
            pageNumber += 1;
            const nextPage = createPaperPage(headerHtml, footerHtml, pageNumber, stagingPages) ?? currentPage;
            if (nextPage !== currentPage) {
                const nextHeader = nextPage.page.querySelector('[data-template-paper-section="header"]');
                const nextFooter = nextPage.page.querySelector('[data-template-paper-section="footer"]');
                if (nextHeader instanceof HTMLElement) {
                    scalePreviewTypography(nextHeader, previewScale);
                }
                if (nextFooter instanceof HTMLElement) {
                    scalePreviewTypography(nextFooter, previewScale);
                }
            }
            nextPage.page.style.setProperty(
                '--template-body-top',
                currentPage.page.style.getPropertyValue('--template-body-top'),
            );
            nextPage.page.style.setProperty(
                '--template-body-bottom',
                currentPage.page.style.getPropertyValue('--template-body-bottom'),
            );
            return nextPage;
        };
        const parsedBody = new DOMParser().parseFromString(bodyHtml, 'text/html');
        scalePreviewTypography(parsedBody.body, previewScale);
        currentPage = paginateContentNodes(parsedBody.body.childNodes, currentPage, createNextPage);

        if (renderVersion !== previewRenderVersion) {
            return;
        }

        const scrollTop = paperWrap.scrollTop;
        paperPages.replaceChildren(...Array.from(stagingPages.children));
        pageCount.textContent = letterText(pageNumber === 1 ? ':count A4 page' : ':count A4 pages', { count: pageNumber });
        stagingPages.remove();
        activePreviewStagingPages = null;
        paperWrap.scrollTop = scrollTop;
        paperWrap.removeAttribute('aria-busy');
        previewSkeleton.hidden = true;
    };

    const updatePreview = () => {
        const renderSection = (section) => {
            const editor = form.querySelector(`[data-template-editor="${section}"]`);
            if (!editor) {
                return '';
            }

            const safeHtml = serializeEditorSection(editor);
            return safeHtml.replace(
                /\{\{\s*([a-z][a-z0-9_]{0,49})\s*\}\}/g,
                (placeholder) => `<span class="template-preview-placeholder">${escapeHtml(placeholder)}</span>`,
            );
        };

        renderPaginatedPreview(
            renderSection('header'),
            renderSection('body'),
            renderSection('footer'),
        );
    };

    let previousPreviewWidth = 0;
    let editorReady = false;
    const previewResizeObserver = new ResizeObserver((entries) => {
        const width = entries[0]?.contentRect.width ?? 0;
        if (width <= 0) {
            return;
        }

        if (!editorReady) {
            previousPreviewWidth = width;
            return;
        }
        if (Math.abs(width - previousPreviewWidth) < 1) {
            return;
        }

        previousPreviewWidth = width;
        updatePreview();
    });
    previewResizeObserver.observe(paperPages);

    const updatePlaceholderSelects = () => {
        form.querySelectorAll('[data-template-placeholder-select]').forEach((select) => {
            const currentValue = select.value;
            const requestFieldOptions = select.querySelector('[data-request-field-options]');
            if (!(requestFieldOptions instanceof HTMLOptGroupElement)) {
                console.error('Template field selector is missing its request fields group.');
                return;
            }
            requestFieldOptions.replaceChildren();
            fields.forEach((field) => {
                if (!field.key) {
                    return;
                }
                requestFieldOptions.append(new Option(`${field.label || field.key} · {{${field.key}}}`, `field:${field.key}`));
            });
            if (currentValue === 'system:reference_number'
                || fields.some((field) => `field:${field.key}` === currentValue)) {
                select.value = currentValue;
            } else {
                select.value = '';
            }
        });
    };

    const updateMemberDataOptions = () => {
        const existingKeys = new Set(
            [...fieldList.querySelectorAll('[data-field-key]')]
                .map((input) => input.value.trim())
                .filter(Boolean),
        );
        form.querySelectorAll('[data-member-data-field-select]').forEach((memberFieldSelect) => {
            if (!(memberFieldSelect instanceof HTMLSelectElement)) {
                return;
            }
            [...memberFieldSelect.options].forEach((option) => {
                if (option.value.startsWith('member:')) {
                    option.disabled = existingKeys.has(option.value.slice('member:'.length));
                }
            });
        });
    };

    const syncFields = () => {
        const rows = [...fieldList.querySelectorAll('[data-template-field-row]')];
        const nextFields = rows.map((row) => {
            const key = row.querySelector('[data-field-key]')?.value.trim() ?? '';
            const memberDataField = memberDataFieldByKey.get(key);
            const keyInput = row.querySelector('[data-field-key]');
            const labelInput = row.querySelector('[data-field-label]');
            const typeSelect = row.querySelector('[data-field-type]');
            const requiredInput = row.querySelector('[data-field-required]');

            if (memberDataField) {
                if (keyInput instanceof HTMLInputElement) {
                    keyInput.readOnly = true;
                }
                if (typeSelect instanceof HTMLSelectElement) {
                    typeSelect.value = memberDataField.type;
                    typeSelect.disabled = true;
                }
                if (requiredInput instanceof HTMLInputElement) {
                    requiredInput.checked = true;
                    requiredInput.disabled = true;
                }
            }
            row.classList.toggle('template-field-member-data', memberDataField !== undefined);

            return {
                key,
                label: labelInput?.value.trim() ?? '',
                type: memberDataField?.type ?? typeSelect?.value ?? 'text',
                required: memberDataField !== undefined || requiredInput?.checked === true,
            };
        });

        const duplicateKeys = nextFields.some((field, index) => (
            field.key && nextFields.findIndex((other) => other.key === field.key) !== index
        ));
        fields.splice(0, fields.length, ...nextFields);
        fieldsJson.value = JSON.stringify(fields);
        updatePlaceholderSelects();
        updateMemberDataOptions();

        if (duplicateKeys) {
            setFeedback(letterText('Request field keys must be unique.'), true);
        } else {
            setFeedback('');
        }
        updatePreview();
    };

    const addFieldRow = (field = { key: '', label: '', type: 'text', required: false }) => {
        const row = document.createElement('div');
        row.className = 'template-field-row';
        row.dataset.templateFieldRow = '';
        const isRecipientNameField = field.key === 'recipient_name';
        const memberDataField = memberDataFieldByKey.get(field.key);
        const resolvedField = memberDataField
            ? {
                ...field,
                label: field.label || letterText(memberDataField.label),
                type: memberDataField.type,
                required: memberDataField.required !== false,
            }
            : field;
        const isMemberDataField = memberDataField !== undefined;
        row.classList.toggle('template-field-member-data', isMemberDataField);
        row.classList.toggle('template-field-identity', isRecipientNameField);

        const labelField = document.createElement('label');
        labelField.className = 'template-field-control template-field-label-control';
        const labelInput = document.createElement('input');
        labelInput.className = 'form-input';
        labelInput.type = 'text';
        labelInput.maxLength = 100;
        labelInput.required = true;
        labelInput.value = resolvedField.label;
        labelInput.placeholder = letterText('Field label');
        labelInput.setAttribute('aria-label', letterText('Field label'));
        labelInput.dataset.fieldLabel = '';
        labelField.append(labelInput);

        const keyField = document.createElement('label');
        keyField.className = 'template-field-control template-field-key-control';
        const keyInput = document.createElement('input');
        keyInput.className = 'form-input';
        keyInput.type = 'text';
        keyInput.maxLength = 50;
        keyInput.pattern = '[a-z][a-z0-9_]{0,49}';
        keyInput.title = letterText('Start with a lowercase letter; use lowercase letters, numbers, and underscores.');
        keyInput.required = true;
        keyInput.readOnly = isRecipientNameField || isMemberDataField;
        keyInput.value = resolvedField.key;
        keyInput.placeholder = letterText('Placeholder key');
        keyInput.setAttribute('aria-label', letterText('Placeholder key'));
        keyInput.dataset.fieldKey = '';
        keyField.append(keyInput);

        const typeField = document.createElement('label');
        typeField.className = 'template-field-control template-field-type-control';
        const typeSelect = document.createElement('select');
        typeSelect.className = 'form-input';
        typeSelect.disabled = isRecipientNameField || isMemberDataField;
        typeSelect.setAttribute('aria-label', letterText('Input type'));
        typeSelect.dataset.fieldType = '';
        fieldTypes.forEach((type) => typeSelect.add(new Option(letterText(type[0].toUpperCase() + type.slice(1)), type)));
        typeSelect.value = resolvedField.type;
        typeField.append(typeSelect);

        const requiredLabel = document.createElement('label');
        requiredLabel.className = 'template-field-required';
        const requiredInput = document.createElement('input');
        requiredInput.type = 'checkbox';
        requiredInput.checked = isRecipientNameField || isMemberDataField || resolvedField.required;
        requiredInput.disabled = isRecipientNameField || isMemberDataField;
        requiredInput.setAttribute('aria-label', letterText('Required'));
        requiredInput.dataset.fieldRequired = '';
        requiredLabel.append(requiredInput, document.createTextNode(` ${letterText('Required')}`));

        const removeButton = document.createElement('button');
        removeButton.className = 'text-action template-field-remove';
        removeButton.type = 'button';
        removeButton.textContent = '×';
        removeButton.disabled = isRecipientNameField;
        removeButton.setAttribute('aria-label', letterText('Remove :field', {
            field: field.label || letterText('request field'),
        }));
        removeButton.addEventListener('click', () => {
            row.remove();
            syncFields();
        });

        [labelInput, keyInput, typeSelect, requiredInput].forEach((input) => {
            input.addEventListener('input', syncFields);
            input.addEventListener('change', syncFields);
        });
        row.append(labelField, keyField, typeField, requiredLabel, removeButton);
        fieldList.append(row);
    };

    const selectEditorImage = (editor, image) => {
        const controls = getSectionControls(editor);
        if (!(controls.width instanceof HTMLInputElement)
            || !(controls.widthOutput instanceof HTMLOutputElement)
            || !(controls.removeImage instanceof HTMLButtonElement)) {
            return;
        }

        activeEditor = editor;
        activeImage = image;
        const widthValue = Number.parseInt(image.style.width.replace('%', ''), 10) || 100;
        controls.width.value = String(widthValue);
        controls.width.disabled = false;
        controls.widthOutput.value = `${widthValue}%`;
        controls.removeImage.disabled = false;
    };

    const editorSelections = new WeakMap();
    const saveEditorSelection = (editor) => {
        const selection = window.getSelection();
        if (!selection?.rangeCount) {
            return;
        }

        const range = selection.getRangeAt(0);
        if (editor.contains(range.commonAncestorContainer)) {
            editorSelections.set(editor, range.cloneRange());
        }
    };

    const restoreEditorSelection = (editor) => {
        editor.focus();
        const selection = window.getSelection();
        if (selection?.rangeCount) {
            const range = selection.getRangeAt(0);
            if (editor.contains(range.commonAncestorContainer)) {
                editorSelections.set(editor, range.cloneRange());
                return;
            }
        }

        const savedRange = editorSelections.get(editor);
        if (savedRange && editor.contains(savedRange.commonAncestorContainer)) {
            selection?.removeAllRanges();
            selection?.addRange(savedRange);
            return;
        }

        const range = document.createRange();
        range.selectNodeContents(editor);
        range.collapse(false);
        selection?.removeAllRanges();
        selection?.addRange(range);
    };

    const normalizeListNesting = (editor) => {
        editor.querySelectorAll('ol, ul').forEach((list) => {
            let previousListItem = null;

            [...list.children].forEach((child) => {
                if (child instanceof HTMLLIElement) {
                    previousListItem = child;
                } else if (previousListItem
                    && (child instanceof HTMLOListElement || child instanceof HTMLUListElement)) {
                    previousListItem.append(child);
                }
            });
        });
    };

    const orderedListDepth = (list, editor) => {
        let depth = 0;
        for (let ancestor = list.parentElement; ancestor && ancestor !== editor; ancestor = ancestor.parentElement) {
            if (ancestor instanceof HTMLOListElement || ancestor instanceof HTMLUListElement) {
                depth += 1;
            }
        }
        return depth;
    };

    const orderedListContext = (list) => ({
        parentItem: list.parentElement?.closest('li') ?? null,
        boundary: list.closest('td, th, blockquote'),
    });

    const previousOrderedList = (lists, index, editor) => {
        const currentList = lists[index];
        if (!(currentList instanceof HTMLOListElement)) {
            return null;
        }

        const depth = orderedListDepth(currentList, editor);
        const context = orderedListContext(currentList);
        for (let candidateIndex = index - 1; candidateIndex >= 0; candidateIndex -= 1) {
            const candidate = lists[candidateIndex];
            const candidateContext = orderedListContext(candidate);
            if (orderedListDepth(candidate, editor) === depth
                && candidateContext.parentItem === context.parentItem
                && candidateContext.boundary === context.boundary) {
                return candidate;
            }
        }

        return null;
    };

    const hasMeaningfulContent = (node) => {
        if (node.nodeType === Node.TEXT_NODE) {
            return Boolean(node.textContent?.trim());
        }
        if (!(node instanceof Element)
            || ['ol', 'ul', 'br'].includes(node.tagName.toLowerCase())) {
            return false;
        }
        if (['img', 'hr', 'table'].includes(node.tagName.toLowerCase())) {
            return true;
        }

        return [...node.childNodes].some(hasMeaningfulContent);
    };

    const orderedListItems = (list) => [...list.children]
        .filter((child) => child instanceof HTMLLIElement);

    const orderedListHasContentBetween = (previousList, currentList) => {
        if (previousList.parentElement !== currentList.parentElement) {
            return true;
        }

        for (let node = previousList.nextSibling; node && node !== currentList; node = node.nextSibling) {
            if (node.nodeType === Node.TEXT_NODE) {
                if (node.textContent?.trim()) {
                    return true;
                }
            } else if (node instanceof Element && hasMeaningfulContent(node)) {
                return true;
            }
        }

        return false;
    };

    const promoteEmptyOrderedListContainers = (editor) => {
        [...editor.querySelectorAll('ol')].reverse().forEach((list) => {
            let changed = true;
            while (changed) {
                changed = false;
                for (const item of [...list.children]) {
                    if (!(item instanceof HTMLLIElement) || hasMeaningfulContent(item)) {
                        continue;
                    }
                    if ([...item.children].some((child) => child instanceof HTMLUListElement)) {
                        continue;
                    }
                    const promotedItems = [...item.children]
                        .filter((child) => child instanceof HTMLOListElement)
                        .flatMap((nested) => [...nested.children]
                            .filter((child) => child instanceof HTMLLIElement));
                    if (promotedItems.length === 0) {
                        continue;
                    }

                    promotedItems.forEach((promoted) => list.insertBefore(promoted, item));
                    item.remove();
                    changed = true;
                    break;
                }
            }
        });
    };

    const normalizeOrderedListStarts = (editor) => {
        const contexts = [];
        [...editor.querySelectorAll('ol')].forEach((list) => {
            const context = {
                parentItem: list.parentElement?.closest('li') ?? null,
                boundary: list.closest('td, th, blockquote'),
                depth: orderedListDepth(list, editor),
            };
            const previous = contexts.find((entry) => (
                entry.parentItem === context.parentItem
                && entry.boundary === context.boundary
                && entry.depth === context.depth
            )) ?? null;
            const startAttribute = parseListNumber(list.getAttribute('start'));
            const itemCount = orderedListItems(list).length;
            const nestedUnderParentItem = list.parentElement instanceof HTMLLIElement;
            let nextStart;

            if (previous === null) {
                nextStart = 1;
            } else if (nestedUnderParentItem) {
                nextStart = previous.end + 1;
            } else if (startAttribute !== null && startAttribute > 1) {
                nextStart = Math.max(startAttribute, previous.end + 1);
            } else if (!orderedListHasContentBetween(previous.list, list)) {
                nextStart = previous.end + 1;
            } else {
                nextStart = 1;
            }

            if (nextStart > 1) {
                list.setAttribute('start', String(nextStart));
            } else {
                list.removeAttribute('start');
            }

            const nextEntry = { ...context, list, end: nextStart + itemCount - 1 };
            if (previous === null) {
                contexts.push(nextEntry);
            } else {
                Object.assign(previous, nextEntry);
            }
        });
    };

    const syncOrderedListMarkers = (editor) => {
        normalizeListNesting(editor);
        promoteEmptyOrderedListContainers(editor);
        normalizeOrderedListStarts(editor);

        const syncListNumbers = (node, parentNumbers = []) => {
            if (node instanceof HTMLOListElement || node instanceof HTMLUListElement) {
                const isOrdered = node instanceof HTMLOListElement;
                let nextNumber = isOrdered ? parseListNumber(node.getAttribute('start')) ?? 1 : null;
                [...node.children].forEach((child) => {
                    if (!(child instanceof HTMLLIElement)) {
                        syncListNumbers(child, parentNumbers);
                        return;
                    }

                    let childNumbers = parentNumbers;
                    if (isOrdered) {
                        const itemNumber = nextNumber;
                        child.setAttribute('data-letter-list-number', [...parentNumbers, itemNumber].join('.'));
                        childNumbers = [...parentNumbers, itemNumber];
                        nextNumber = itemNumber + 1;
                    } else {
                        child.removeAttribute('data-letter-list-number');
                    }

                    const hasNestedList = child.querySelector('ol, ul') !== null;
                    if (isOrdered && hasNestedList && !hasMeaningfulContent(child)) {
                        child.setAttribute('data-letter-list-container', 'true');
                    } else {
                        child.removeAttribute('data-letter-list-container');
                    }

                    [...child.childNodes].forEach((nested) => syncListNumbers(nested, childNumbers));
                });
                return;
            }

            [...node.childNodes].forEach((child) => syncListNumbers(child, parentNumbers));
        };
        syncListNumbers(editor);

        editor.querySelectorAll('li').forEach((listItem) => {
            const textNodes = [];
            const walker = document.createTreeWalker(listItem, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const textNode = walker.currentNode;
                if (textNode.textContent?.trim()
                    && textNode.parentElement?.closest('li') === listItem) {
                    textNodes.push(textNode);
                }
            }

            orderedListMarkerAttributes.forEach(({ attribute, isStyled }) => {
                const isUniformlyStyled = listItem.parentElement instanceof HTMLOListElement
                    && textNodes.length > 0
                    && textNodes.every((textNode) => {
                        const parent = textNode.parentElement;
                        if (!(parent instanceof HTMLElement)) {
                            return false;
                        }
                        if (attribute !== 'data-letter-marker-underline') {
                            return isStyled(window.getComputedStyle(parent));
                        }

                        for (let element = parent; element instanceof HTMLElement; element = element.parentElement) {
                            if (isStyled(window.getComputedStyle(element))) {
                                return true;
                            }
                            if (element === listItem) {
                                break;
                            }
                        }
                        return false;
                    });

                if (isUniformlyStyled) {
                    listItem.setAttribute(attribute, 'true');
                } else {
                    listItem.removeAttribute(attribute);
                }
            });
        });
    };

    const getEditorRange = (editor) => {
        const selection = window.getSelection();
        if (!selection?.rangeCount) {
            return null;
        }

        const range = selection.getRangeAt(0);
        return editor.contains(range.startContainer) && editor.contains(range.endContainer)
            ? range
            : null;
    };

    const inlineFormattingTags = new Set(['strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'span']);

    const inlineFormattingAncestors = (node, boundary) => {
        const ancestors = [];
        let element = node instanceof Node ? node.parentElement : null;
        while (element && element !== boundary) {
            const tag = element.tagName.toLowerCase();
            if (inlineFormattingTags.has(tag) && (tag !== 'span' || element.getAttribute('style'))) {
                ancestors.unshift(element);
            }
            element = element.parentElement;
        }

        return ancestors;
    };

    const cloneInlineWrapper = (ancestor) => {
        const wrapper = document.createElement(ancestor.tagName.toLowerCase());
        const style = ancestor.getAttribute('style');
        if (style) {
            wrapper.setAttribute('style', style);
        }

        return wrapper;
    };

    const matchesInlineWrapper = (element, ancestor) => (
        element instanceof Element
        && element.tagName.toLowerCase() === ancestor.tagName.toLowerCase()
        && (element.getAttribute('style') ?? '') === (ancestor.getAttribute('style') ?? '')
    );

    const wrapAllChildren = (container, ancestors) => {
        if (ancestors.length === 0 || !container.firstChild) {
            return;
        }

        const wrappers = ancestors.map((ancestor) => cloneInlineWrapper(ancestor));
        wrappers.forEach((wrapper, index) => {
            if (index > 0) {
                wrappers[index - 1].append(wrapper);
            }
        });
        const nodes = [...container.childNodes];
        nodes.forEach((node) => wrappers[wrappers.length - 1].append(node));
        container.append(wrappers[0]);
    };

    const wrapBoundaryChild = (container, child, ancestors) => {
        if (!child || ancestors.length === 0) {
            return;
        }

        let target = child;
        for (let index = ancestors.length - 1; index >= 0; index -= 1) {
            if (matchesInlineWrapper(target, ancestors[index])) {
                continue;
            }
            const wrapper = cloneInlineWrapper(ancestors[index]);
            target.parentNode.insertBefore(wrapper, target);
            wrapper.append(target);
            target = wrapper;
        }
    };

    const serializeEditorRangeHtml = (range, editor) => {
        const container = document.createElement('div');
        container.append(range.cloneContents());

        const startAncestors = inlineFormattingAncestors(range.startContainer, editor);
        const endAncestors = inlineFormattingAncestors(range.endContainer, editor);
        const endSet = new Set(endAncestors);
        const startSet = new Set(startAncestors);
        const commonAncestors = startAncestors.filter((ancestor) => endSet.has(ancestor));
        const startOnlyAncestors = startAncestors.filter((ancestor) => !endSet.has(ancestor));
        const endOnlyAncestors = endAncestors.filter((ancestor) => !startSet.has(ancestor));

        const endChild = container.lastChild;
        wrapBoundaryChild(container, container.firstChild, startOnlyAncestors);
        wrapBoundaryChild(container, endChild, endOnlyAncestors);
        wrapAllChildren(container, commonAncestors);

        return sanitizeEditorHtml(container.innerHTML);
    };

    const getPlainTextFromTransfer = (transfer) => {
        if (!transfer) {
            return null;
        }

        const plainText = transfer.getData('text/plain');
        if (plainText !== '') {
            return plainText;
        }

        const html = transfer.getData('text/html');
        if (html === '') {
            return null;
        }

        return new DOMParser().parseFromString(html, 'text/html').body.innerText;
    };

    const getCaretRangeAtPoint = (editor, x, y) => {
        const caretPosition = document.caretPositionFromPoint?.(x, y);
        if (caretPosition && editor.contains(caretPosition.offsetNode)) {
            const range = document.createRange();
            range.setStart(caretPosition.offsetNode, caretPosition.offset);
            range.collapse(true);
            return range;
        }

        const range = document.caretRangeFromPoint?.(x, y);
        return range && editor.contains(range.startContainer) ? range : null;
    };

    const isTextTransfer = (transfer) => transfer
        && [...transfer.types].some((type) => type === 'text/plain' || type === 'text/html');
    let activeEditorDrag = null;

    const getBlockToStartListAfter = (editor) => {
        const selection = window.getSelection();
        if (!selection?.rangeCount || !selection.isCollapsed) {
            return null;
        }

        const range = selection.getRangeAt(0);
        if (!editor.contains(range.startContainer)) {
            return null;
        }

        const anchor = range.startContainer instanceof Element
            ? range.startContainer
            : range.startContainer.parentElement;
        const block = anchor?.closest('p, div, h1, h2, h3, h4, h5, h6, blockquote, pre');
        if (!(block instanceof HTMLElement)
            || block === editor
            || !editor.contains(block)
            || block.closest('li')) {
            return null;
        }

        const beforeCaret = document.createRange();
        beforeCaret.selectNodeContents(block);
        beforeCaret.setEnd(range.startContainer, range.startOffset);
        if (!beforeCaret.toString().trim()) {
            return null;
        }

        const afterCaret = document.createRange();
        afterCaret.selectNodeContents(block);
        afterCaret.setStart(range.startContainer, range.startOffset);
        return afterCaret.toString().trim() ? null : block;
    };

    const handleEmptyListItemEnter = (editor, event) => {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing) {
            return false;
        }

        const selection = window.getSelection();
        if (!selection?.rangeCount || !selection.isCollapsed) {
            return false;
        }

        const range = selection.getRangeAt(0);
        const anchor = range.startContainer instanceof Element
            ? range.startContainer
            : range.startContainer.parentElement;
        const listItem = anchor?.closest('li');
        const list = listItem?.parentElement;
        if (!(listItem instanceof HTMLLIElement)
            || !editor.contains(listItem)
            || !(list instanceof HTMLOListElement || list instanceof HTMLUListElement)
            || listItem.textContent?.trim()
            || listItem.querySelector('img, table, hr, ol, ul')) {
            return false;
        }

        const nestedParentItem = list.parentElement instanceof HTMLLIElement
            ? list.parentElement
            : null;
        const outerList = nestedParentItem?.parentElement;
        if (nestedParentItem
            && !(outerList instanceof HTMLOListElement || outerList instanceof HTMLUListElement)) {
            return false;
        }

        const parent = nestedParentItem ? null : list.parentElement;
        const listItems = nestedParentItem
            ? []
            : [...list.children].filter((child) => child instanceof HTMLLIElement);
        const listItemIndex = listItems.indexOf(listItem);
        if (!nestedParentItem && (!parent || listItemIndex < 0)) {
            return false;
        }

        event.preventDefault();
        let caretTarget;
        if (nestedParentItem) {
            const siblingItem = document.createElement('li');
            siblingItem.append(document.createElement('br'));
            outerList.insertBefore(siblingItem, nestedParentItem.nextSibling);
            listItem.remove();
            if (![...list.children].some((child) => child instanceof HTMLLIElement)) {
                list.remove();
            }
            caretTarget = siblingItem;
        } else {
            const hasPreviousItems = listItemIndex > 0;
            const hasFollowingItems = listItemIndex < listItems.length - 1;
            const followingList = hasFollowingItems ? list.cloneNode(false) : null;
            const referenceNode = list.nextSibling;
            if (followingList) {
                let followingNode = listItem.nextSibling;
                while (followingNode) {
                    const nextNode = followingNode.nextSibling;
                    followingList.append(followingNode);
                    followingNode = nextNode;
                }
                if (followingList instanceof HTMLOListElement) {
                    const nextNumber = (parseListNumber(list.getAttribute('start')) ?? 1)
                        + listItemIndex
                        + (hasPreviousItems ? 1 : 0);
                    if (parseListNumber(String(nextNumber)) !== null) {
                        if (nextNumber === 1) {
                            followingList.removeAttribute('start');
                        } else {
                            followingList.setAttribute('start', String(nextNumber));
                        }
                    }
                }
            }

            listItem.remove();
            if (!hasPreviousItems) {
                list.remove();
            }

            const paragraph = document.createElement('p');
            paragraph.append(document.createElement('br'));
            parent.insertBefore(paragraph, hasPreviousItems ? list.nextSibling : referenceNode);
            if (followingList) {
                parent.insertBefore(followingList, referenceNode);
            }
            caretTarget = paragraph;
        }

        range.selectNodeContents(caretTarget);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
        syncOrderedListMarkers(editor);
        saveEditorSelection(editor);
        updateHiddenSection(editor);
        updatePreview();
        return true;
    };

    const textAlignmentBlockSelector = 'p, div, li, h1, h2, h3, h4, blockquote, pre, th, td';
    const nearestTextAlignmentBlock = (editor, node) => {
        if (!(node instanceof Node)) {
            return null;
        }

        let element = node instanceof Element ? node : node.parentElement;
        while (element && element !== editor) {
            if (element.matches(textAlignmentBlockSelector)) {
                return element;
            }
            element = element.parentElement;
        }

        return null;
    };

    const getTextAlignmentTargets = (editor, range) => {
        if (range.collapsed) {
            const block = nearestTextAlignmentBlock(editor, range.startContainer);
            if (block && !block.querySelector(textAlignmentBlockSelector)) {
                return [block];
            }

            const boundaryNode = range.startContainer instanceof Element
                ? range.startContainer.childNodes[range.startOffset]
                    ?? range.startContainer.childNodes[range.startOffset - 1]
                : range.startContainer;
            const boundaryBlock = nearestTextAlignmentBlock(editor, boundaryNode);
            if (boundaryBlock) {
                return [boundaryBlock.querySelector(textAlignmentBlockSelector) ?? boundaryBlock];
            }
            if (block) {
                return [block];
            }
        } else {
            const selectedBlocks = [...editor.querySelectorAll(textAlignmentBlockSelector)]
                .filter((element) => !element.querySelector(textAlignmentBlockSelector)
                    && range.intersectsNode(element));
            if (selectedBlocks.length) {
                return selectedBlocks;
            }
        }

        const selectedNodes = range.collapsed
            ? [range.startContainer instanceof Element
                ? range.startContainer.childNodes[range.startOffset]
                    ?? range.startContainer.childNodes[range.startOffset - 1]
                : range.startContainer]
            : [...editor.childNodes].filter((node) => range.intersectsNode(node));
        const inlineNodes = selectedNodes
            .filter((node) => node instanceof Node && node.parentNode)
            .map((node) => {
                let topLevelNode = node;
                while (topLevelNode.parentNode && topLevelNode.parentNode !== editor) {
                    topLevelNode = topLevelNode.parentNode;
                }
                return topLevelNode.parentNode === editor ? topLevelNode : null;
            })
            .filter((node) => node instanceof Node)
            .filter((node) => !(node instanceof Element)
                || (!node.matches(textAlignmentBlockSelector)
                    && !node.querySelector(textAlignmentBlockSelector)));

        if (!inlineNodes.length) {
            return [];
        }

        const wrapper = document.createElement('div');
        editor.insertBefore(wrapper, inlineNodes[0]);
        inlineNodes.forEach((node) => wrapper.append(node));

        return [wrapper];
    };

    const insertNodeAtSelection = (editor, node) => {
        restoreEditorSelection(editor);
        const selection = window.getSelection();
        if (!selection?.rangeCount) {
            editor.append(node);
            return;
        }

        const range = selection.getRangeAt(0);
        range.deleteContents();
        range.insertNode(node);
        range.setStartAfter(node);
        range.collapse(true);
        selection.removeAllRanges();
        selection.addRange(range);
    };

    const createSpaceBetweenTable = (selectedContent = null) => {
        const table = document.createElement('table');
        table.className = 'letter-space-between';
        table.style.width = '100%';
        table.style.tableLayout = 'fixed';
        table.style.borderCollapse = 'collapse';

        const row = table.createTBody().insertRow();
        const leftCell = row.insertCell();
        leftCell.style.width = '50%';
        const rightCell = row.insertCell();
        rightCell.style.width = '50%';

        if (selectedContent) {
            leftCell.append(selectedContent);
        } else {
            leftCell.append(document.createElement('br'));
        }
        rightCell.append(document.createElement('br'));

        return table;
    };

    const createTemplateTable = (rowCount, columnCount) => {
        const table = document.createElement('table');
        table.className = 'letter-template-table';
        table.style.width = '100%';
        table.style.tableLayout = 'fixed';
        table.style.borderCollapse = 'collapse';

        const body = document.createElement('tbody');
        for (let rowIndex = 0; rowIndex < rowCount; rowIndex += 1) {
            const row = document.createElement('tr');
            for (let columnIndex = 0; columnIndex < columnCount; columnIndex += 1) {
                const cell = document.createElement('td');
                cell.append(document.createElement('br'));
                row.append(cell);
            }
            body.append(row);
        }

        table.append(body);
        return table;
    };

    const tableActionButtons = [...form.querySelectorAll('[data-template-table-action]')];
    const tableActions = form.querySelector('.template-table-actions');
    const updateTableActionButtons = () => {
        const table = selectedTemplateTable instanceof HTMLTableElement && selectedTemplateTable.isConnected
            ? selectedTemplateTable
            : null;
        const rowCount = table?.rows.length ?? 0;
        const columnCount = table?.rows[0]?.cells.length ?? 0;

        if (tableActions instanceof HTMLElement) {
            tableActions.hidden = !table;
        }
        tableActionButtons.forEach((button) => {
            const action = button.dataset.templateTableAction;
            button.disabled = !table
                || (action === 'remove-row' && rowCount <= 1)
                || (action === 'remove-column' && columnCount <= 1);
        });
    };
    const selectedTableCell = () => {
        if (!(activeEditor instanceof HTMLElement) || !(selectedTemplateTable instanceof HTMLTableElement)) {
            return null;
        }

        const range = editorSelections.get(activeEditor);
        const node = range?.startContainer;
        const element = node instanceof Element ? node : node?.parentElement;
        const cell = element?.closest('td, th');
        return cell instanceof HTMLTableCellElement && cell.closest('table') === selectedTemplateTable
            ? cell
            : null;
    };
    const focusTemplateTableCell = (cell) => {
        const editor = activeEditor;
        if (!(editor instanceof HTMLElement) || !editor.contains(cell)) {
            return;
        }

        editor.focus();
        const range = document.createRange();
        range.selectNodeContents(cell);
        range.collapse(true);
        const selection = window.getSelection();
        selection?.removeAllRanges();
        selection?.addRange(range);
        saveEditorSelection(editor);
        updateTableActionButtons();
    };
    const updateSelectedTemplateTable = () => {
        const selection = window.getSelection();
        const node = selection?.anchorNode;
        if (!(activeEditor instanceof HTMLElement) || !node || !activeEditor.contains(node)) {
            selectedTemplateTable = null;
            updateTableActionButtons();
            return;
        }

        const element = node instanceof Element ? node : node.parentElement;
        const table = element?.closest('table.letter-template-table');
        selectedTemplateTable = table instanceof HTMLTableElement ? table : null;
        updateTableActionButtons();
    };

    tableActionButtons.forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            const table = selectedTemplateTable;
            if (!(table instanceof HTMLTableElement) || !table.isConnected) {
                selectedTemplateTable = null;
                updateTableActionButtons();
                return;
            }

            const action = button.dataset.templateTableAction;
            const cell = selectedTableCell();
            const row = cell?.parentElement instanceof HTMLTableRowElement ? cell.parentElement : null;
            const rowIndex = row ? [...table.rows].indexOf(row) : table.rows.length - 1;
            const columnIndex = cell?.cellIndex ?? 0;
            let focusCell = null;

            if (action === 'add-row') {
                const body = table.tBodies[0] ?? table.createTBody();
                const bodyRowIndex = row?.parentElement === body
                    ? [...body.rows].indexOf(row) + 1
                    : body.rows.length;
                const newRow = body.insertRow(bodyRowIndex);
                const columnCount = table.rows[0]?.cells.length ?? 1;
                for (let index = 0; index < columnCount; index += 1) {
                    const newCell = newRow.insertCell();
                    newCell.append(document.createElement('br'));
                }
                focusCell = newRow.cells[Math.min(columnIndex, newRow.cells.length - 1)];
            } else if (action === 'remove-row' && table.rows.length > 1 && row) {
                row.remove();
                const nextRow = table.rows[Math.min(rowIndex, table.rows.length - 1)];
                focusCell = nextRow?.cells[Math.min(columnIndex, nextRow.cells.length - 1)] ?? null;
            } else if (action === 'add-column') {
                [...table.rows].forEach((tableRow) => {
                    const newCell = tableRow.insertCell(Math.min(columnIndex + 1, tableRow.cells.length));
                    newCell.append(document.createElement('br'));
                });
                focusCell = table.rows[Math.max(0, rowIndex)]?.cells[columnIndex + 1] ?? null;
            } else if (action === 'remove-column' && (table.rows[0]?.cells.length ?? 0) > 1) {
                [...table.rows].forEach((tableRow) => {
                    if (tableRow.cells.length > columnIndex) {
                        tableRow.deleteCell(columnIndex);
                    }
                });
                const nextRow = table.rows[Math.max(0, Math.min(rowIndex, table.rows.length - 1))];
                focusCell = nextRow?.cells[Math.min(columnIndex, nextRow.cells.length - 1)] ?? null;
            }

            if (focusCell instanceof HTMLTableCellElement) {
                focusTemplateTableCell(focusCell);
            } else {
                updateTableActionButtons();
            }
            if (activeEditor instanceof HTMLElement) {
                updateHiddenSection(activeEditor);
                updatePreview();
            }
        });
    });

    fields.forEach((field) => addFieldRow(field));
    updateMemberDataOptions();
    if (fields.length === 0) {
        setFeedback(letterText('Could not read the saved request fields. Add them again before saving.'), true);
    }

    editors.forEach((editor) => {
        const controls = getSectionControls(editor);
        if (controls.source instanceof HTMLTextAreaElement) {
            const savedHtml = sanitizeEditorHtml(controls.source.value, { preserveSectionFontSize: true });
            const parsed = new DOMParser().parseFromString(savedHtml, 'text/html');
            const wrapper = parsed.body.childNodes.length === 1
                ? parsed.body.firstElementChild
                : null;
            const savedFamily = wrapper instanceof HTMLDivElement
                ? editorFontFamilies.find((family) => (
                    family.toLowerCase() === wrapper.style.fontFamily.replace(/^['"]|['"]$/g, '').toLowerCase()
                ))
                : null;
            const savedSize = wrapper instanceof HTMLDivElement
                && editorFontSizes.includes(wrapper.style.fontSize)
                ? wrapper.style.fontSize
                : null;

            if (savedFamily && savedSize
                && controls.fontFamily instanceof HTMLSelectElement
                && controls.fontSize instanceof HTMLSelectElement) {
                controls.fontFamily.value = savedFamily;
                controls.fontSize.value = savedSize;
                editor.innerHTML = wrapper.innerHTML;
            } else {
                editor.innerHTML = savedHtml;
            }
            syncOrderedListMarkers(editor);
            stripInlineFontSizes(editor);
            applySectionTypography(editor);
            updateHiddenSection(editor);
        }

        editor.addEventListener('focus', () => {
            activeEditor = editor;
            saveEditorSelection(editor);
            updateSelectedTemplateTable();
            activeImage = null;
            const { width, widthOutput, removeImage } = getSectionControls(editor);
            if (width instanceof HTMLInputElement) {
                width.disabled = true;
            }
            if (widthOutput instanceof HTMLOutputElement) {
                widthOutput.value = letterText('Select an image to resize');
            }
            if (removeImage instanceof HTMLButtonElement) {
                removeImage.disabled = true;
            }
        });
        editor.addEventListener('keydown', (event) => {
            handleEmptyListItemEnter(editor, event);
        });
        editor.addEventListener('blur', (event) => {
            if (event.relatedTarget instanceof Node
                && tableActions instanceof HTMLElement
                && tableActions.contains(event.relatedTarget)) {
                return;
            }

            selectedTemplateTable = null;
            updateTableActionButtons();
        });
        editor.addEventListener('input', () => {
            activeEditor = editor;
            syncOrderedListMarkers(editor);
            saveEditorSelection(editor);
            updateSelectedTemplateTable();
            updateHiddenSection(editor);
            updatePreview();
        });
        editor.addEventListener('mouseup', () => {
            saveEditorSelection(editor);
            updateSelectedTemplateTable();
        });
        editor.addEventListener('keyup', () => {
            saveEditorSelection(editor);
            updateSelectedTemplateTable();
        });
        editor.addEventListener('click', (event) => {
            updateSelectedTemplateTable();
            if (event.target instanceof HTMLImageElement && editor.contains(event.target)) {
                selectEditorImage(editor, event.target);
            }
        });
        editor.addEventListener('paste', (event) => {
            event.preventDefault();
            const html = sanitizeEditorHtml(event.clipboardData?.getData('text/html') ?? '');
            const text = getPlainTextFromTransfer(event.clipboardData);
            if (html !== '') {
                document.execCommand('insertHTML', false, html);
            } else if (text !== null && text !== '') {
                document.execCommand('insertText', false, text);
            }
        });
        editor.addEventListener('dragstart', (event) => {
            const range = getEditorRange(editor);
            if (!event.dataTransfer || !range || range.collapsed) {
                return;
            }

            const text = range.toString();
            if (!text) {
                return;
            }

            const html = serializeEditorRangeHtml(range, editor);
            event.dataTransfer.clearData();
            event.dataTransfer.setData('text/plain', text);
            if (html !== '') {
                event.dataTransfer.setData('text/html', html);
            }
            event.dataTransfer.effectAllowed = 'copyMove';
            activeEditorDrag = { editor, range: range.cloneRange() };
        });
        editor.addEventListener('dragend', () => {
            if (activeEditorDrag?.editor === editor) {
                activeEditorDrag = null;
            }
        });
        editor.addEventListener('dragover', (event) => {
            if (!isTextTransfer(event.dataTransfer)) {
                return;
            }

            event.preventDefault();
            event.dataTransfer.dropEffect = activeEditorDrag ? 'move' : 'copy';
        });
        editor.addEventListener('drop', (event) => {
            const html = sanitizeEditorHtml(event.dataTransfer?.getData('text/html') ?? '');
            const text = getPlainTextFromTransfer(event.dataTransfer);
            if ((html === '' && text === null) || (html === '' && text === '')) {
                return;
            }

            event.preventDefault();
            const dropRange = getCaretRangeAtPoint(editor, event.clientX, event.clientY);
            editor.focus();
            const selection = window.getSelection();
            if (dropRange && selection) {
                selection.removeAllRanges();
                selection.addRange(dropRange);
            } else {
                restoreEditorSelection(editor);
            }

            const draggedSelection = activeEditorDrag;
            activeEditorDrag = null;
            const shouldMove = draggedSelection
                && draggedSelection.range
                && dropRange
                && event.dataTransfer?.dropEffect !== 'copy';
            if (shouldMove) {
                if (draggedSelection.editor === editor
                    && draggedSelection.range.compareBoundaryPoints(Range.START_TO_START, dropRange) <= 0
                    && draggedSelection.range.compareBoundaryPoints(Range.END_TO_START, dropRange) >= 0) {
                    return;
                }

                draggedSelection.range.deleteContents();
                if (draggedSelection.editor !== editor) {
                    syncOrderedListMarkers(draggedSelection.editor);
                    updateHiddenSection(draggedSelection.editor);
                    updatePreview();
                }

                if (selection) {
                    selection.removeAllRanges();
                    selection.addRange(dropRange);
                }
            }

            if (html !== '') {
                document.execCommand('insertHTML', false, html);
            } else if (text !== null && text !== '') {
                document.execCommand('insertText', false, text);
            }
            syncOrderedListMarkers(editor);
            saveEditorSelection(editor);
            updateHiddenSection(editor);
            updatePreview();
        });
    });

    const artworkCanvas = form.querySelector('[data-letterhead-canvas]');
    const artworkInput = form.querySelector('[data-letterhead-image-input]');
    const artworkLayerList = form.querySelector('[data-letterhead-layer-list]');
    const artworkLayerControls = form.querySelector('[data-letterhead-layer-controls]');
    const artworkHeightInput = form.querySelector('[data-letterhead-height]');
    const artworkHeightOutput = form.querySelector('[data-letterhead-height-output]');
    const artworkWidthInput = form.querySelector('[data-letterhead-layer-width]');
    const artworkWidthOutput = form.querySelector('[data-letterhead-layer-width-output]');
    const artworkDimensions = form.querySelector('[data-letterhead-dimensions]');
    const artworkSlots = {
        header: { height: 27, maxHeight: 42, layers: [], edited: false },
        footer: { height: 20, maxHeight: 32, layers: [], edited: false },
    };
    const artworkLogicalWidth = 794;
    const artworkPixelWidth = 2480;
    let activeArtworkSlot = 'header';
    let selectedArtworkLayerId = null;
    let artworkDrag = null;
    let draggedArtworkLayerId = null;
    let artworkReady = false;

    const currentArtworkSlot = () => artworkSlots[activeArtworkSlot];
    const selectedArtworkLayer = () => currentArtworkSlot().layers
        .find((layer) => layer.id === selectedArtworkLayerId) ?? null;
    const artworkImageWidth = (image) => image.naturalWidth || image.width;
    const artworkImageHeight = (image) => image.naturalHeight || image.height;
    const artworkCanvasHeight = (slot) => Math.round(artworkPixelWidth * slot.height / 210);

    const artworkContentBounds = (slot) => {
        const canvasHeight = artworkLogicalWidth * slot.height / 210;
        const visibleLayers = slot.layers.map((layer) => ({
            top: Math.max(0, layer.y),
            bottom: Math.min(
                canvasHeight,
                layer.y + layer.width * artworkImageHeight(layer.image) / artworkImageWidth(layer.image),
            ),
        })).filter((bounds) => bounds.bottom > bounds.top);
        if (visibleLayers.length === 0) {
            return null;
        }

        return {
            top: Math.floor(Math.min(...visibleLayers.map((bounds) => bounds.top))),
            bottom: Math.ceil(Math.max(...visibleLayers.map((bounds) => bounds.bottom))),
        };
    };

    const renderArtworkToCanvas = (canvas, slotName, includeSelection = false, cropToContent = false) => {
        const slot = artworkSlots[slotName];
        const contentBounds = cropToContent ? artworkContentBounds(slot) : null;
        const scale = artworkPixelWidth / artworkLogicalWidth;
        canvas.width = artworkPixelWidth;
        canvas.height = contentBounds
            ? Math.max(1, Math.ceil((contentBounds.bottom - contentBounds.top) * scale))
            : artworkCanvasHeight(slot);
        const context = canvas.getContext('2d');
        if (!context) {
            throw new Error(letterText('The artwork canvas is unavailable.'));
        }

        context.clearRect(0, 0, canvas.width, canvas.height);
        context.setTransform(
            scale,
            0,
            0,
            scale,
            0,
            contentBounds ? -contentBounds.top * scale : 0,
        );
        context.imageSmoothingEnabled = true;
        context.imageSmoothingQuality = 'high';
        slot.layers.forEach((layer) => {
            const height = layer.width * artworkImageHeight(layer.image) / artworkImageWidth(layer.image);
            context.drawImage(layer.image, layer.x, layer.y, layer.width, height);
            if (includeSelection && layer.id === selectedArtworkLayerId && slotName === activeArtworkSlot) {
                context.save();
                context.strokeStyle = '#315696';
                context.lineWidth = 1.5;
                context.setLineDash([5, 3]);
                context.strokeRect(layer.x, layer.y, layer.width, height);
                context.restore();
            }
        });
        context.setTransform(1, 0, 0, 1, 0, 0);
    };

    const setArtworkImage = (slotName, dataUrl) => {
        const editor = form.querySelector(`[data-template-editor="${slotName}"]`);
        if (!(editor instanceof HTMLElement)) {
            return;
        }

        let image = editor.querySelector(`img[data-template-artwork="${slotName}"]`);
        if (!artworkSlots[slotName].layers.length) {
            if (!artworkSlots[slotName].edited) {
                return true;
            }
            image?.remove();
        } else {
            if (typeof dataUrl !== 'string'
                || !imageDataPattern.test(dataUrl)
                || dataUrl.length > 4 * Math.ceil(maxImageBytes / 3) + 32) {
                setFeedback(letterText('This artwork is too large to save. Remove layers or reduce its height.'), true);
                return false;
            }

            if (!(image instanceof HTMLImageElement)) {
                image = document.createElement('img');
                image.dataset.templateArtwork = slotName;
                image.alt = letterText(slotName === 'header' ? 'Header image' : 'Footer image');
            }
            image.src = dataUrl;
            if (slotName === 'header') {
                editor.insertBefore(image, editor.firstChild);
            } else {
                editor.append(image);
            }
        }

        updateHiddenSection(editor);
        updatePreview();
        return true;
    };

    const syncArtworkSlot = (slotName) => {
        const slot = artworkSlots[slotName];
        if (!slot.layers.length) {
            setArtworkImage(slotName, '');
            return true;
        }

        const exportCanvas = document.createElement('canvas');
        try {
            if (!artworkContentBounds(slot)) {
                setFeedback(letterText('The artwork has no visible content.'), true);
                return false;
            }
            renderArtworkToCanvas(exportCanvas, slotName, false, true);
            return setArtworkImage(slotName, exportCanvas.toDataURL('image/webp', 0.9));
        } catch (error) {
            setFeedback(error instanceof Error ? error.message : letterText('The artwork could not be saved.'), true);
            return false;
        }
    };

    const updateArtworkControls = () => {
        const slot = currentArtworkSlot();
        const selected = selectedArtworkLayer();
        if (artworkLayerControls instanceof HTMLElement) {
            artworkLayerControls.hidden = !selected;
        }
        if (artworkWidthInput instanceof HTMLInputElement && artworkWidthOutput instanceof HTMLOutputElement) {
            const width = selected ? Math.round(selected.width / artworkLogicalWidth * 100) : 25;
            artworkWidthInput.value = String(width);
            artworkWidthOutput.value = `${width}%`;
            artworkWidthOutput.textContent = `${width}%`;
        }
        if (artworkHeightInput instanceof HTMLInputElement && artworkHeightOutput instanceof HTMLOutputElement) {
            artworkHeightInput.max = String(slot.maxHeight);
            artworkHeightInput.value = String(slot.height);
            artworkHeightOutput.value = `${slot.height} mm`;
            artworkHeightOutput.textContent = `${slot.height} mm`;
        }
        if (artworkDimensions instanceof HTMLElement) {
            artworkDimensions.textContent = letterText(
                'Canvas: :width × :height px · 210 × :mm mm · transparent background',
                { width: artworkPixelWidth, height: artworkCanvasHeight(slot), mm: slot.height },
            );
        }
        if (!(artworkLayerList instanceof HTMLElement)) {
            return;
        }
        if (!slot.layers.length) {
            artworkLayerList.textContent = letterText('No images yet. Upload one or more images to start composing.');
            return;
        }

        const visibleLayers = [...slot.layers].reverse();
        artworkLayerList.replaceChildren(...visibleLayers.map((layer) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `template-letterhead-layer${layer.id === selectedArtworkLayerId ? ' is-selected' : ''}`;
            button.textContent = layer.fileName;
            button.title = layer.fileName;
            button.draggable = true;
            button.dataset.letterheadLayerId = layer.id;
            button.addEventListener('dragstart', (event) => {
                draggedArtworkLayerId = layer.id;
                if (event.dataTransfer) {
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', layer.id);
                }
            });
            button.addEventListener('dragover', (event) => {
                event.preventDefault();
                if (event.dataTransfer) {
                    event.dataTransfer.dropEffect = 'move';
                }
            });
            button.addEventListener('drop', (event) => {
                event.preventDefault();
                const sourceId = event.dataTransfer?.getData('text/plain') || draggedArtworkLayerId;
                if (!sourceId || sourceId === layer.id) {
                    return;
                }
                const displayOrder = [...currentArtworkSlot().layers].reverse();
                const sourceIndex = displayOrder.findIndex((item) => item.id === sourceId);
                const targetIndex = displayOrder.findIndex((item) => item.id === layer.id);
                if (sourceIndex < 0 || targetIndex < 0) {
                    return;
                }
                const [dragged] = displayOrder.splice(sourceIndex, 1);
                displayOrder.splice(targetIndex, 0, dragged);
                currentArtworkSlot().layers = displayOrder.reverse();
                drawArtwork();
                syncArtworkSlot(activeArtworkSlot);
            });
            button.addEventListener('click', () => {
                selectedArtworkLayerId = layer.id;
                drawArtwork();
            });
            return button;
        }));
    };

    const drawArtwork = () => {
        if (!(artworkCanvas instanceof HTMLCanvasElement)) {
            return;
        }
        renderArtworkToCanvas(artworkCanvas, activeArtworkSlot, true);
        updateArtworkControls();
    };

    const loadArtworkImage = (src) => new Promise((resolve, reject) => {
        const image = new Image();
        image.addEventListener('load', () => resolve(image), { once: true });
        image.addEventListener('error', () => reject(new Error(letterText('The image could not be read.'))), { once: true });
        image.src = src;
    });

    const importExistingArtwork = async (slotName) => {
        const editor = form.querySelector(`[data-template-editor="${slotName}"]`);
        if (!(editor instanceof HTMLElement)) {
            return;
        }

        const existingImages = [...editor.querySelectorAll('img')];
        if (!existingImages.length) {
            return;
        }

        const slot = artworkSlots[slotName];
        const canvasHeight = artworkLogicalWidth * slot.height / 210;
        const importedLayers = await Promise.all(existingImages.map(async (image, index) => {
            const bitmap = await loadArtworkImage(image.src);
            const widthMatch = /^(\d+(?:\.\d+)?)%$/.exec(image.style.width);
            const percent = widthMatch ? Number(widthMatch[1]) : 100;
            const width = artworkLogicalWidth * Math.min(100, Math.max(5, percent)) / 100;
            const height = width * artworkImageHeight(bitmap) / artworkImageWidth(bitmap);
            return {
                id: `existing-${slotName}-${index}-${Date.now()}`,
                fileName: image.alt || letterText('Existing image'),
                image: bitmap,
                x: (artworkLogicalWidth - width) / 2,
                y: Math.max(0, (canvasHeight - height) / 2),
                width,
            };
        }));
        slot.layers = importedLayers;
        slot.edited = true;
        if (slotName === activeArtworkSlot) {
            selectedArtworkLayerId = importedLayers[0]?.id ?? null;
        }
        existingImages.forEach((image) => image.remove());
        updateHiddenSection(editor);
        syncArtworkSlot(slotName);
    };

    const initializeArtwork = async () => {
        const hasExistingArtwork = ['header', 'footer'].some((slotName) => (
            form.querySelector(`[data-template-editor="${slotName}"] img`)
        ));
        const saveButtons = [...form.querySelectorAll('button[type="submit"]')];
        if (hasExistingArtwork) {
            saveButtons.forEach((button) => { button.disabled = true; });
            setFeedback(letterText('Loading header and footer artwork…'));
        }
        try {
            await importExistingArtwork('header');
            await importExistingArtwork('footer');
        } catch (error) {
            setFeedback(error instanceof Error ? error.message : letterText('The image could not be read.'), true);
        } finally {
            artworkReady = true;
            if (hasExistingArtwork) {
                saveButtons.forEach((button) => { button.disabled = false; });
            }
            if (hasExistingArtwork && !feedback.classList.contains('is-error')) {
                setFeedback('');
            }
            drawArtwork();
            updatePreview();
            editorReady = true;
            editorCard.removeAttribute('aria-busy');
            editorSkeleton.remove();
        }
    };

    const artworkCanvasPoint = (event) => {
        const rectangle = artworkCanvas.getBoundingClientRect();
        return {
            x: (event.clientX - rectangle.left) / rectangle.width * artworkLogicalWidth,
            y: (event.clientY - rectangle.top) / rectangle.width * artworkLogicalWidth,
        };
    };

    artworkInput?.addEventListener('change', async () => {
        const files = [...(artworkInput.files ?? [])];
        const supportedTypes = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
        for (const file of files) {
            if (!supportedTypes.includes(file.type)) {
                setFeedback(letterText('Choose a PNG, JPEG, GIF, or WebP image.'), true);
                continue;
            }

            try {
                const image = await createImageBitmap(file);
                const slot = currentArtworkSlot();
                const canvasHeight = artworkLogicalWidth * slot.height / 210;
                const fitWidth = canvasHeight * artworkImageWidth(image) / artworkImageHeight(image);
                const width = Math.min(artworkLogicalWidth * 0.25, fitWidth);
                const height = width * artworkImageHeight(image) / artworkImageWidth(image);
                const layer = {
                    id: `layer-${Date.now()}-${Math.random().toString(16).slice(2, 8)}`,
                    fileName: file.name,
                    image,
                    x: Math.max(0, (artworkLogicalWidth - width) / 2),
                    y: Math.max(0, (canvasHeight - height) / 2),
                    width,
                };
                slot.layers.push(layer);
                slot.edited = true;
                selectedArtworkLayerId = layer.id;
                drawArtwork();
                syncArtworkSlot(activeArtworkSlot);
                setFeedback('');
            } catch (error) {
                setFeedback(error instanceof Error ? error.message : letterText('The image could not be read.'), true);
            }
        }
        artworkInput.value = '';
    });

    form.querySelectorAll('[data-letterhead-slot]').forEach((button) => {
        button.addEventListener('click', () => {
            const nextSlot = button.dataset.letterheadSlot;
            if (nextSlot !== 'header' && nextSlot !== 'footer') {
                return;
            }
            activeArtworkSlot = nextSlot;
            selectedArtworkLayerId = artworkSlots[nextSlot].layers[0]?.id ?? null;
            form.querySelectorAll('[data-letterhead-slot]').forEach((item) => {
                const selected = item === button;
                item.classList.toggle('is-active', selected);
                item.setAttribute('aria-selected', String(selected));
                item.tabIndex = selected ? 0 : -1;
            });
            drawArtwork();
        });
        button.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) {
                return;
            }
            event.preventDefault();
            const nextSlot = button.dataset.letterheadSlot === 'header' ? 'footer' : 'header';
            const nextButton = form.querySelector(`[data-letterhead-slot="${nextSlot}"]`);
            nextButton?.click();
            nextButton?.focus();
        });
    });

    artworkHeightInput?.addEventListener('input', () => {
        currentArtworkSlot().height = Math.min(
            currentArtworkSlot().maxHeight,
            Math.max(5, Number(artworkHeightInput.value)),
        );
        drawArtwork();
        syncArtworkSlot(activeArtworkSlot);
    });

    artworkWidthInput?.addEventListener('input', () => {
        const layer = selectedArtworkLayer();
        if (!layer) {
            return;
        }
        const width = artworkLogicalWidth * Math.min(100, Math.max(5, Number(artworkWidthInput.value))) / 100;
        const centerX = layer.x + layer.width / 2;
        layer.width = width;
        layer.x = Number(artworkWidthInput.value) === 100
            ? 0
            : Math.max(-width + 20, Math.min(artworkLogicalWidth - 20, centerX - width / 2));
        drawArtwork();
        syncArtworkSlot(activeArtworkSlot);
    });

    form.querySelectorAll('[data-letterhead-center]').forEach((button) => {
        button.addEventListener('click', () => {
            const layer = selectedArtworkLayer();
            if (!layer) {
                return;
            }
            const canvasHeight = artworkLogicalWidth * currentArtworkSlot().height / 210;
            if (button.dataset.letterheadCenter === 'horizontal') {
                layer.x = (artworkLogicalWidth - layer.width) / 2;
            } else {
                const height = layer.width * artworkImageHeight(layer.image) / artworkImageWidth(layer.image);
                layer.y = (canvasHeight - height) / 2;
            }
            drawArtwork();
            syncArtworkSlot(activeArtworkSlot);
        });
    });

    form.querySelector('[data-letterhead-remove]')?.addEventListener('click', () => {
        const slot = currentArtworkSlot();
        const index = slot.layers.findIndex((layer) => layer.id === selectedArtworkLayerId);
        if (index < 0) {
            return;
        }
        const [removed] = slot.layers.splice(index, 1);
        slot.edited = true;
        removed.image.close?.();
        selectedArtworkLayerId = null;
        drawArtwork();
        syncArtworkSlot(activeArtworkSlot);
    });

    artworkCanvas?.addEventListener('pointerdown', (event) => {
        const point = artworkCanvasPoint(event);
        const layer = [...currentArtworkSlot().layers].reverse().find((item) => {
            const height = item.width * artworkImageHeight(item.image) / artworkImageWidth(item.image);
            return point.x >= item.x && point.x <= item.x + item.width
                && point.y >= item.y && point.y <= item.y + height;
        });
        selectedArtworkLayerId = layer?.id ?? null;
        if (layer) {
            artworkDrag = { id: layer.id, offsetX: point.x - layer.x, offsetY: point.y - layer.y };
            artworkCanvas.setPointerCapture(event.pointerId);
        } else {
            artworkDrag = null;
        }
        drawArtwork();
    });

    artworkCanvas?.addEventListener('pointermove', (event) => {
        if (!artworkDrag) {
            return;
        }
        const layer = currentArtworkSlot().layers.find((item) => item.id === artworkDrag.id);
        if (!layer) {
            return;
        }
        const point = artworkCanvasPoint(event);
        const height = layer.width * artworkImageHeight(layer.image) / artworkImageWidth(layer.image);
        const canvasHeight = artworkLogicalWidth * currentArtworkSlot().height / 210;
        layer.x = Math.max(-layer.width + 20, Math.min(artworkLogicalWidth - 20, point.x - artworkDrag.offsetX));
        layer.y = Math.max(-height + 20, Math.min(canvasHeight - 20, point.y - artworkDrag.offsetY));
        drawArtwork();
        syncArtworkSlot(activeArtworkSlot);
    });

    const finishArtworkDrag = () => { artworkDrag = null; };
    artworkCanvas?.addEventListener('pointerup', finishArtworkDrag);
    artworkCanvas?.addEventListener('pointercancel', finishArtworkDrag);

    document.addEventListener('selectionchange', () => {
        if (activeEditor instanceof HTMLElement) {
            saveEditorSelection(activeEditor);
            updateSelectedTemplateTable();
        }
    });

    form.querySelector('[data-add-template-field]')?.addEventListener('click', () => {
        const index = fieldList.children.length + 1;
        addFieldRow({ key: `field_${index}`, label: letterText('New field'), type: 'text', required: false });
        syncFields();
        fieldList.lastElementChild?.querySelector('[data-field-label]')?.focus();
    });

    form.querySelectorAll('[data-member-data-field-select]').forEach((memberFieldSelect) => {
        memberFieldSelect.addEventListener('change', () => {
            const selectedValue = memberFieldSelect.value;
            const isPlaceholderSelect = memberFieldSelect.hasAttribute('data-template-placeholder-select');
            if (isPlaceholderSelect && !selectedValue.startsWith('member:')) {
                return;
            }
            const memberFieldKey = selectedValue.startsWith('member:')
                ? selectedValue.slice('member:'.length)
                : selectedValue;
            if (!memberFieldKey) {
                return;
            }
            const memberDataField = memberDataFieldByKey.get(memberFieldKey);
            if (!memberDataField || fields.some((field) => field.key === memberDataField.key)) {
                memberFieldSelect.value = '';
                return;
            }

            addFieldRow({
                ...memberDataField,
                label: letterText(memberDataField.label),
                required: memberDataField.required !== false,
            });
            memberFieldSelect.value = '';
            syncFields();
            if (isPlaceholderSelect) {
                memberFieldSelect.value = `field:${memberFieldKey}`;
            }
            if (!form.querySelector('[data-template-panel="fields"]')?.hidden) {
                fieldList.lastElementChild?.querySelector('[data-field-label]')?.focus();
            }
        });
    });

    form.querySelectorAll('[data-template-tab]').forEach((tab) => {
        tab.addEventListener('click', () => {
            const selectedSection = tab.dataset.templateTab;
            form.querySelectorAll('[data-template-tab]').forEach((item) => {
                const selected = item === tab;
                item.classList.toggle('is-active', selected);
                item.setAttribute('aria-selected', String(selected));
                item.tabIndex = selected ? 0 : -1;
            });
            form.querySelectorAll('[data-template-panel]').forEach((panel) => {
                panel.hidden = panel.dataset.templatePanel !== selectedSection;
            });
            activeEditor = form.querySelector(`[data-template-editor="${selectedSection}"]`) ?? activeEditor;
        });
        tab.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) {
                return;
            }
            event.preventDefault();
            const tabs = [...form.querySelectorAll('[data-template-tab]')];
            const index = tabs.indexOf(tab);
            const offset = event.key === 'ArrowRight' ? 1 : -1;
            tabs[(index + offset + tabs.length) % tabs.length].click();
            tabs[(index + offset + tabs.length) % tabs.length].focus();
        });
    });

    form.querySelectorAll('[data-template-format]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            if (!(activeEditor instanceof HTMLElement)) {
                return;
            }
            restoreEditorSelection(activeEditor);
            const format = button.dataset.templateFormat;
            const blockToStartListAfter = ['insertUnorderedList', 'insertOrderedList'].includes(format)
                ? getBlockToStartListAfter(activeEditor)
                : null;
            if (blockToStartListAfter) {
                const list = document.createElement(format === 'insertOrderedList' ? 'ol' : 'ul');
                const listItem = document.createElement('li');
                listItem.append(document.createElement('br'));
                list.append(listItem);
                blockToStartListAfter.after(list);

                const range = document.createRange();
                range.selectNodeContents(listItem);
                range.collapse(true);
                const selection = window.getSelection();
                selection?.removeAllRanges();
                selection?.addRange(range);
            } else {
                document.execCommand(format, false);
            }
            syncOrderedListMarkers(activeEditor);
            saveEditorSelection(activeEditor);
            updateHiddenSection(activeEditor);
            updatePreview();
        });
    });

    form.querySelectorAll('[data-template-continue-numbering]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            if (!(activeEditor instanceof HTMLElement)) {
                return;
            }

            restoreEditorSelection(activeEditor);
            const selectedOrderedList = () => {
                const selection = window.getSelection();
                if (!selection?.rangeCount) {
                    return null;
                }

                const node = selection.getRangeAt(0).startContainer;
                const element = node instanceof Element ? node : node.parentElement;
                const listItem = element?.closest('li');
                return listItem instanceof HTMLLIElement
                    && activeEditor.contains(listItem)
                    && listItem.parentElement instanceof HTMLOListElement
                    ? listItem.parentElement
                    : null;
            };
            let currentList = selectedOrderedList();
            if (!currentList) {
                document.execCommand('insertOrderedList', false);
                normalizeListNesting(activeEditor);
                currentList = selectedOrderedList();
            }
            if (!currentList) {
                setFeedback(letterText('A numbered list could not be created at the current selection.'), true);
                return;
            }

            const lists = [...activeEditor.querySelectorAll('ol')];
            const currentIndex = lists.indexOf(currentList);
            const previousList = previousOrderedList(lists, currentIndex, activeEditor);

            if (previousList) {
                let nextNumber = parseListNumber(previousList.getAttribute('start')) ?? 1;
                [...previousList.children]
                    .filter((child) => child instanceof HTMLLIElement)
                    .forEach(() => { nextNumber += 1; });
                currentList.setAttribute('start', String(nextNumber));
            }

            syncOrderedListMarkers(activeEditor);
            saveEditorSelection(activeEditor);
            updateHiddenSection(activeEditor);
            updatePreview();
            setFeedback(previousList
                ? ''
                : letterText('No previous numbered list was found; the current list number was kept.'));
        });
    });

    form.querySelectorAll('[data-template-align]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            if (!(activeEditor instanceof HTMLElement)) {
                return;
            }

            const alignment = button.dataset.templateAlign;
            if (!['left', 'center', 'right', 'justify'].includes(alignment ?? '')) {
                console.error('The selected text alignment is not supported.');
                return;
            }

            restoreEditorSelection(activeEditor);
            const selection = window.getSelection();
            if (!selection?.rangeCount) {
                return;
            }

            getTextAlignmentTargets(activeEditor, selection.getRangeAt(0))
                .forEach((element) => { element.style.textAlign = alignment; });
            saveEditorSelection(activeEditor);
            updateHiddenSection(activeEditor);
            updatePreview();
        });
    });

    form.querySelectorAll('[data-insert-space-between]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            const panel = button.closest('[data-template-panel]');
            const editor = panel?.querySelector('[data-template-editor]');
            if (!(editor instanceof HTMLElement)) {
                console.error('The selected template editor is missing.');
                return;
            }

            activeEditor = editor;
            restoreEditorSelection(editor);
            const selection = window.getSelection();
            const selectedRange = selection?.rangeCount ? selection.getRangeAt(0) : null;
            const hasSelection = selectedRange !== null && !selectedRange.collapsed;
            const table = createSpaceBetweenTable(hasSelection ? selectedRange.cloneContents() : null);
            insertNodeAtSelection(editor, table);

            const focusCell = table.rows[0]?.cells[hasSelection ? 1 : 0];
            if (focusCell) {
                const range = document.createRange();
                range.selectNodeContents(focusCell);
                range.collapse(false);
                const selection = window.getSelection();
                selection?.removeAllRanges();
                selection?.addRange(range);
                saveEditorSelection(editor);
            }

            updateHiddenSection(editor);
            updatePreview();
        });
    });

    form.querySelectorAll('[data-insert-template-table]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            const editor = button.closest('[data-template-panel]')?.querySelector('[data-template-editor]');
            if (!(editor instanceof HTMLElement)) {
                console.error('The selected template editor is missing.');
                return;
            }

            activeEditor = editor;
            saveEditorSelection(editor);
            if (typeof tableDialog.showModal !== 'function') {
                console.error('The table size dialog is not supported by this browser.');
                return;
            }
            tableDialog.showModal();
            tableRowsInput.focus();
            tableRowsInput.select();
        });
    });

    tableCancelButton.addEventListener('click', () => tableDialog.close());
    tableCreateButton.addEventListener('click', () => {
        if (!tableRowsInput.reportValidity() || !tableColumnsInput.reportValidity()) {
            return;
        }

        const rowCount = Number(tableRowsInput.value);
        const columnCount = Number(tableColumnsInput.value);
        if (!Number.isInteger(rowCount) || !Number.isInteger(columnCount)
            || rowCount < 1 || rowCount > 50 || columnCount < 1 || columnCount > 20) {
            return;
        }

        const editor = activeEditor;
        if (!(editor instanceof HTMLElement)) {
            console.error('The selected template editor is missing.');
            tableDialog.close();
            return;
        }

        tableDialog.close();
        const table = createTemplateTable(rowCount, columnCount);
        insertNodeAtSelection(editor, table);
        selectedTemplateTable = table;
        const firstCell = table.rows[0]?.cells[0];
        if (firstCell) {
            focusTemplateTableCell(firstCell);
        }
        updateHiddenSection(editor);
        updatePreview();
    });

    form.querySelectorAll('[data-template-font-family], [data-template-font-size]').forEach((control) => {
        control.addEventListener('change', () => {
            const panel = control.closest('[data-template-panel]');
            const editor = panel?.querySelector('[data-template-editor]');
            if (!(editor instanceof HTMLElement)) {
                console.error('Template font controls are missing their editor.');
                return;
            }

            applySectionTypography(editor);
            stripInlineFontSizes(editor);
            updateHiddenSection(editor);
            updatePreview();
        });
    });

    form.querySelectorAll('[data-insert-template-placeholder]').forEach((button) => {
        button.addEventListener('click', () => {
            const panel = button.closest('[data-template-panel]');
            const select = panel?.querySelector('[data-template-placeholder-select]');
            if (!(activeEditor instanceof HTMLElement) || !(select instanceof HTMLSelectElement)) {
                setFeedback(letterText('Choose a field or system value before inserting a placeholder.'), true);
                return;
            }
            const placeholderKey = select.value.startsWith('field:')
                ? select.value.slice('field:'.length)
                : select.value === 'system:reference_number'
                    ? 'reference_number'
                    : null;
            if (!placeholderKey) {
                setFeedback(letterText('Choose a field or system value before inserting a placeholder.'), true);
                return;
            }
            insertNodeAtSelection(activeEditor, document.createTextNode(`{{${placeholderKey}}}`));
            updateHiddenSection(activeEditor);
            updatePreview();
            setFeedback('');
        });
    });

    form.querySelectorAll('[data-insert-template-image]').forEach((button) => {
        button.addEventListener('click', () => {
            const panel = button.closest('[data-template-panel]');
            pendingImageEditor = panel?.querySelector('[data-template-editor]') ?? null;
            const imageInput = form.querySelector('[data-template-image-input]');
            if (imageInput instanceof HTMLInputElement) {
                imageInput.value = '';
                imageInput.click();
            }
        });
    });

    const imageInput = form.querySelector('[data-template-image-input]');
    imageInput?.addEventListener('change', () => {
        const file = imageInput.files?.[0];
        const editor = pendingImageEditor;
        if (!file || !(editor instanceof HTMLElement)) {
            return;
        }
        if (!['image/png', 'image/jpeg'].includes(file.type) || file.size > maxImageBytes) {
            setFeedback(letterText('Choose a PNG or JPEG image up to 5 MB.'), true);
            return;
        }
        if (editor.querySelectorAll('img').length >= 2) {
            setFeedback(letterText('Each section can contain up to two images.'), true);
            return;
        }

        const reader = new FileReader();
        reader.addEventListener('load', () => {
            if (typeof reader.result !== 'string' || !imageDataPattern.test(reader.result)) {
                setFeedback(letterText('This image could not be read. Choose a valid PNG or JPEG file.'), true);
                return;
            }

            const image = new Image();
            image.addEventListener('load', () => {
                if (image.naturalWidth > 2400 || image.naturalHeight > 2400) {
                    setFeedback(letterText('Images must be no larger than 2400 × 2400 pixels.'), true);
                    return;
                }

                const insertedImage = document.createElement('img');
                insertedImage.src = reader.result;
                insertedImage.alt = file.name.replace(/\.[^.]+$/, '').slice(0, 200);
                insertedImage.style.width = '80%';
                insertNodeAtSelection(editor, insertedImage);
                selectEditorImage(editor, insertedImage);
                updateHiddenSection(editor);
                updatePreview();
                setFeedback('');
            });
            image.addEventListener('error', () => setFeedback(letterText('This is not a valid image file.'), true));
            image.src = reader.result;
        });
        reader.addEventListener('error', () => setFeedback(letterText('The image could not be read.'), true));
        reader.readAsDataURL(file);
    });

    form.querySelectorAll('[data-template-image-width]').forEach((width) => {
        width.addEventListener('input', () => {
            const editor = width.closest('[data-template-panel]')?.querySelector('[data-template-editor]');
            const { widthOutput } = editor instanceof HTMLElement ? getSectionControls(editor) : {};
            if (!(activeImage instanceof HTMLImageElement) || !editor?.contains(activeImage)) {
                return;
            }
            activeImage.style.width = `${width.value}%`;
            if (widthOutput instanceof HTMLOutputElement) {
                widthOutput.value = `${width.value}%`;
            }
            updateHiddenSection(editor);
            updatePreview();
        });
    });

    form.querySelectorAll('[data-remove-template-image]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!(activeImage instanceof HTMLImageElement)) {
                return;
            }
            const editor = activeImage.closest('[data-template-editor]');
            activeImage.remove();
            activeImage = null;
            if (editor instanceof HTMLElement) {
                const { width, widthOutput, removeImage } = getSectionControls(editor);
                if (width instanceof HTMLInputElement) {
                    width.disabled = true;
                }
                if (widthOutput instanceof HTMLOutputElement) {
                    widthOutput.value = letterText('Select an image to resize');
                }
                if (removeImage instanceof HTMLButtonElement) {
                    removeImage.disabled = true;
                }
                updateHiddenSection(editor);
                updatePreview();
            }
        });
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!artworkReady) {
            setFeedback(letterText('Please wait for the existing artwork to finish loading.'), true);
            return;
        }
        if (!syncArtworkSlot('header') || !syncArtworkSlot('footer')) {
            return;
        }
        editors.forEach(updateHiddenSection);
        const contentPayload = new URLSearchParams();
        editors.forEach((editor) => {
            const { source } = getSectionControls(editor);
            if (source instanceof HTMLTextAreaElement) {
                const parsed = new DOMParser().parseFromString(source.value, 'text/html');
                parsed.body.querySelectorAll('img').forEach((image) => image.removeAttribute('src'));
                contentPayload.set(`${editor.dataset.templateEditor}_html`, parsed.body.innerHTML);
            }
        });
        if (new TextEncoder().encode(contentPayload.toString()).byteLength > maxTemplateContentBytes) {
            setFeedback(letterText('Template content must not exceed 7 MB in total.'), true);
            return;
        }
        syncFields();

        const submitButton = form.querySelector('button[type="submit"]');
        const uploadedIds = [];
        const pendingUploads = [];
        const genericError = letterText('Unable to save template. Please try again.');
        let uploadKey = null;
        let totalChunks = 0;
        let completedChunks = 0;
        let preparedImages = 0;
        const sourceElements = [...form.querySelectorAll('[data-template-source]')]
            .filter((source) => source instanceof HTMLTextAreaElement);
        const totalImages = sourceElements.reduce((count, source) => {
            const parsed = new DOMParser().parseFromString(source.value, 'text/html');
            return count + parsed.body.querySelectorAll('img').length;
        }, 0);

        lockPageForSave();
        updateSaveProgress(0, letterText('Preparing template…'));
        if (submitButton instanceof HTMLButtonElement) {
            submitButton.disabled = true;
        }

        const uploadId = () => {
            if (typeof crypto.randomUUID === 'function') {
                return crypto.randomUUID();
            }

            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 0x0f) | 0x40;
            bytes[8] = (bytes[8] & 0x3f) | 0x80;
            const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
            return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
        };

        const readResponse = async (response) => {
            const body = await response.text();
            let data = {};
            try {
                data = body ? JSON.parse(body) : {};
            } catch {
                data = {};
            }

            if (!response.ok) {
                const validationMessage = Object.values(data.errors ?? {}).flat()[0];
                throw new Error(validationMessage ?? data.message ?? genericError);
            }

            return data;
        };

        const prepareBytes = (bytes, contentType, label) => {
            if (bytes.byteLength === 0) {
                return null;
            }

            const upload = { id: uploadId(), bytes, contentType, label };
            pendingUploads.push(upload);
            return upload.id;
        };

        const stageBytes = async (upload) => {
            const { id, bytes, contentType, label } = upload;
            const chunkCount = Math.ceil(bytes.byteLength / uploadChunkBytes);
            const csrfToken = form.querySelector('input[name="_token"]')?.value ?? '';
            uploadedIds.push(id);
            let completedAssetChunks = 0;

            const uploadChunk = async (index) => {
                const start = index * uploadChunkBytes;
                const chunk = bytes.slice(start, Math.min(start + uploadChunkBytes, bytes.byteLength));
                const initializationVector = crypto.getRandomValues(new Uint8Array(12));
                const protectedChunk = new Uint8Array(await crypto.subtle.encrypt({
                    name: 'AES-GCM',
                    iv: initializationVector,
                    additionalData: new TextEncoder().encode('template-content-upload'),
                }, uploadKey, chunk));
                const payload = new Uint8Array(initializationVector.length + protectedChunk.length);
                payload.set(initializationVector);
                payload.set(protectedChunk, initializationVector.length);
                let binary = '';
                payload.forEach((byte) => { binary += String.fromCharCode(byte); });
                const encodedChunk = btoa(binary)
                    .replaceAll('+', '-')
                    .replaceAll('/', '_')
                    .replace(/=+$/, '');
                const chunkUrl = form.dataset.uploadChunkUrl
                    .replace('UPLOAD_ID', id)
                    .replace('CHUNK_INDEX', String(index))
                    .replace('CHUNK_COUNT', String(chunkCount));
                const response = await fetch(`${chunkUrl}?chunk_data=${encodedChunk}`, {
                    method: 'PUT',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Upload-Content-Type': contentType,
                    },
                });
                await readResponse(response);
                completedChunks += 1;
                completedAssetChunks += 1;
                const progress = 10 + (80 * completedChunks / totalChunks);
                updateSaveProgress(
                    progress,
                    `${letterText('Uploading')} ${label} (${completedAssetChunks}/${chunkCount} ${letterText('chunks')})…`,
                );
            };

            for (let start = 0; start < chunkCount; start += 10) {
                const end = Math.min(start + 10, chunkCount);
                const results = await Promise.allSettled(
                    Array.from({ length: end - start }, (_, offset) => uploadChunk(start + offset)),
                );
                const failed = results.find((result) => result.status === 'rejected');
                if (failed?.status === 'rejected') {
                    throw failed.reason;
                }
            }
        };

        const prepareImages = async (html, section) => {
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            for (const image of parsed.body.querySelectorAll('img')) {
                updateSaveProgress(
                    totalImages ? (8 * preparedImages / totalImages) : 0,
                    `${letterText('Preparing artwork')} (${preparedImages + 1}/${totalImages})…`,
                );
                const match = image.getAttribute('src')?.match(imageDataPattern);
                if (!match) {
                    throw new Error(letterText('This image could not be read. Choose a valid PNG or JPEG file.'));
                }

                const binary = atob(match[2]);
                let bytes = new Uint8Array(binary.length);
                for (let index = 0; index < binary.length; index += 1) {
                    bytes[index] = binary.charCodeAt(index);
                }

                let contentType = match[1];
                if (contentType !== 'image/webp') {
                    const bitmap = await createImageBitmap(new Blob([bytes], { type: contentType }));
                    const canvas = document.createElement('canvas');
                    canvas.width = bitmap.width;
                    canvas.height = bitmap.height;
                    const context = canvas.getContext('2d');
                    if (!context) {
                        bitmap.close();
                        throw new Error(letterText('The image could not be prepared for saving.'));
                    }
                    context.drawImage(bitmap, 0, 0);
                    bitmap.close();
                    const optimized = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.9));
                    if (optimized instanceof Blob && optimized.type === 'image/webp' && optimized.size < bytes.byteLength) {
                        bytes = new Uint8Array(await optimized.arrayBuffer());
                        contentType = optimized.type;
                    }
                }

                const sectionLabel = section === 'header'
                    ? letterText('Header artwork')
                    : section === 'footer'
                        ? letterText('Footer artwork')
                        : letterText('Body artwork');
                const imageUploadId = prepareBytes(bytes, contentType, sectionLabel);
                image.setAttribute('src', `template-image-upload:${imageUploadId}`);
                preparedImages += 1;
                updateSaveProgress(
                    totalImages ? (8 * preparedImages / totalImages) : 8,
                    `${letterText('Preparing artwork')} (${preparedImages}/${totalImages})…`,
                );
            }

            return parsed.body.innerHTML;
        };

        try {
            const csrfToken = form.querySelector('input[name="_token"]')?.value ?? '';
            const keyMaterial = await crypto.subtle.digest(
                'SHA-256',
                new TextEncoder().encode(`template-content-upload:${csrfToken}`),
            );
            uploadKey = await crypto.subtle.importKey('raw', keyMaterial, 'AES-GCM', false, ['encrypt']);

            const payload = Object.fromEntries(new FormData(form).entries());
            const method = form.querySelector('input[name="_method"]')?.value ?? 'POST';
            delete payload._token;
            delete payload._method;

            for (const section of ['header', 'body', 'footer']) {
                const source = form.querySelector(`[data-template-source="${section}"]`);
                if (!(source instanceof HTMLTextAreaElement) || source.value === '') {
                    delete payload[`${section}_html`];
                    continue;
                }

                const preparedHtml = await prepareImages(source.value, section);
                const htmlBytes = new TextEncoder().encode(preparedHtml);
                const sectionLabel = section === 'header'
                    ? letterText('Header section')
                    : section === 'footer'
                        ? letterText('Footer section')
                        : letterText('Body section');
                const htmlUploadId = prepareBytes(htmlBytes, 'text/html', sectionLabel);
                if (htmlUploadId) {
                    payload[`${section}_html_upload_id`] = htmlUploadId;
                    delete payload[`${section}_html`];
                } else {
                    payload[`${section}_html`] = '';
                }
            }

            const payloadBytes = new TextEncoder().encode(JSON.stringify(payload));
            const payloadUploadId = prepareBytes(payloadBytes, 'application/json', letterText('Template data'));
            totalChunks = pendingUploads.reduce(
                (count, upload) => count + Math.ceil(upload.bytes.byteLength / uploadChunkBytes),
                0,
            );
            updateSaveProgress(10, letterText('Uploading template content…'));
            for (const upload of pendingUploads) {
                await stageBytes(upload);
            }

            updateSaveProgress(92, letterText('Saving template to the database…'));
            const saveUrl = new URL(form.action);
            saveUrl.searchParams.set('payload_upload_id', payloadUploadId);
            const response = await fetch(saveUrl, {
                method,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            const result = await readResponse(response);
            if (typeof result.redirect !== 'string') {
                throw new Error(genericError);
            }
            updateSaveProgress(100, letterText('Template saved. Redirecting…'));
            unlockPageAfterSave();
            window.location.assign(result.redirect);
        } catch (error) {
            updateSaveProgress(saveProgress.value, letterText('Save failed. Cleaning up staged content…'));
            await Promise.allSettled(uploadedIds.map((id) => {
                const deleteUrl = form.dataset.uploadDeleteUrl.replace('UPLOAD_ID', id);
                const csrfToken = form.querySelector('input[name="_token"]')?.value ?? '';
                return fetch(deleteUrl, {
                    method: 'DELETE',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                });
            }));
            setFeedback(error instanceof Error ? error.message : genericError, true);
        } finally {
            if (submitButton instanceof HTMLButtonElement) {
                submitButton.disabled = false;
            }
            unlockPageAfterSave();
        }
    });

    updatePlaceholderSelects();
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            void initializeArtwork();
        });
    });
});
