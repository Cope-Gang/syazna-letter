import './letter-template-builder.js';
import { paginateTableAcrossPages } from './letter-table-pagination.js';

const letterText = (key) => window.letterStrings?.[key] ?? key;
const dashboardLayout = document.querySelector('.dashboard-layout');
const isAuthPage = document.body.classList.contains('auth-page');
const sidebarToggleButtons = [...document.querySelectorAll('[data-sidebar-toggle]')];

document.querySelectorAll('form.filter-panel').forEach((form, index) => {
    let searchTimeout;
    const fields = document.createElement('div');
    fields.className = 'filter-fields';
    fields.id = `filter-fields-${index + 1}`;
    while (form.firstChild) {
        fields.append(form.firstChild);
    }

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'filter-toggle';
    toggle.setAttribute('aria-controls', fields.id);
    toggle.setAttribute('aria-expanded', 'false');
    toggle.textContent = letterText('Show filters');
    toggle.addEventListener('click', () => {
        const expanded = toggle.getAttribute('aria-expanded') !== 'true';
        form.classList.toggle('is-expanded', expanded);
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.textContent = letterText(expanded ? 'Hide filters' : 'Show filters');
    });

    form.classList.add('filter-disclosed');
    form.append(toggle, fields);

    const submitFilters = () => {
        window.clearTimeout(searchTimeout);
        searchTimeout = undefined;
        form.requestSubmit();
    };

    form.addEventListener('input', (event) => {
        if (!(event.target instanceof HTMLInputElement) || event.target.type === 'hidden') {
            return;
        }

        window.clearTimeout(searchTimeout);
        searchTimeout = window.setTimeout(submitFilters, 350);
    });
    form.addEventListener('change', submitFilters);
    form.addEventListener('submit', () => window.clearTimeout(searchTimeout));
});

const themePreferenceKey = 'syazna-letter.theme';
const themeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
let selectedTheme = 'system';
let themeTransitionTimeout;

try {
    const savedTheme = window.localStorage.getItem(themePreferenceKey);
    selectedTheme = ['light', 'dark', 'system'].includes(savedTheme) ? savedTheme : 'system';
} catch (error) {
    console.error('Unable to read the saved theme preference.', error);
}

const applyTheme = (animate = false) => {
    const root = document.documentElement;
    if (animate) {
        window.clearTimeout(themeTransitionTimeout);
        root.classList.add('theme-transitioning');
        themeTransitionTimeout = window.setTimeout(() => {
            root.classList.remove('theme-transitioning');
            themeTransitionTimeout = undefined;
        }, 260);
    }

    const dark = !isAuthPage && (selectedTheme === 'dark'
        || (selectedTheme === 'system' && themeMediaQuery.matches));
    root.dataset.theme = dark ? 'dark' : 'light';
    document.querySelectorAll('[data-theme-choice]').forEach((button) => {
        const selected = button.dataset.themeChoice === selectedTheme;
        button.setAttribute('aria-pressed', String(selected));
        button.classList.toggle('is-selected', selected);
    });
};

applyTheme();
themeMediaQuery.addEventListener('change', () => {
    if (selectedTheme === 'system') {
        applyTheme(true);
    }
});

document.querySelectorAll('[data-theme-choice]').forEach((button) => {
    button.addEventListener('click', () => {
        const theme = button.dataset.themeChoice;
        if (!['light', 'dark', 'system'].includes(theme)) {
            console.error('An unsupported theme was selected.');
            return;
        }

        selectedTheme = theme;
        try {
            window.localStorage.setItem(themePreferenceKey, selectedTheme);
        } catch (error) {
            console.error('Unable to save the theme preference.', error);
        }
        applyTheme(true);
    });
});

document.querySelectorAll('[data-sidebar-settings]').forEach((settings) => {
    const trigger = settings.querySelector('[data-sidebar-settings-trigger]');
    const menu = settings.querySelector('#sidebar-settings-menu');

    if (!(trigger instanceof HTMLButtonElement) || !(menu instanceof HTMLElement)) {
        console.error('Sidebar settings are missing their trigger or menu.');
        return;
    }

    const setOpen = (open) => {
        menu.hidden = !open;
        trigger.setAttribute('aria-expanded', String(open));
        settings.classList.toggle('is-open', open);
    };

    trigger.addEventListener('click', () => setOpen(menu.hidden));
    document.addEventListener('click', (event) => {
        if (event.target instanceof Node && !settings.contains(event.target) && !menu.hidden) {
            setOpen(false);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !menu.hidden) {
            setOpen(false);
            trigger.focus();
        }
    });
});

if (dashboardLayout instanceof HTMLElement && sidebarToggleButtons.length > 0) {
    const sidebarPreferenceKey = 'syazna-letter.sidebar-hidden';
    let sidebarVisible = true;

    try {
        sidebarVisible = window.localStorage.getItem(sidebarPreferenceKey) !== 'true';
    } catch (error) {
        console.error('Unable to read the saved sidebar preference.', error);
    }

    const renderSidebarVisibility = () => {
        dashboardLayout.classList.toggle('is-sidebar-hidden', !sidebarVisible);
        sidebarToggleButtons.forEach((button) => {
            button.setAttribute('aria-expanded', String(sidebarVisible));
            const label = letterText(sidebarVisible ? 'Hide sidebar' : 'Show sidebar');
            button.setAttribute('aria-label', label);
            button.setAttribute('title', label);

            const labelElement = button.querySelector('[data-sidebar-toggle-label]');
            if (labelElement instanceof HTMLElement) {
                labelElement.textContent = label;
            }
        });
    };

    renderSidebarVisibility();
    sidebarToggleButtons.forEach((button) => {
        button.addEventListener('click', () => {
            sidebarVisible = !sidebarVisible;
            renderSidebarVisibility();

            try {
                window.localStorage.setItem(sidebarPreferenceKey, String(!sidebarVisible));
            } catch (error) {
                console.error('Unable to save the sidebar preference.', error);
            }

            if (!sidebarVisible && button.closest('.dashboard-sidebar')) {
                document.querySelector('.topbar-sidebar-toggle')?.focus();
            }
        });
    });
}

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    const input = document.getElementById(toggle.dataset.passwordToggle);

    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const showPassword = input.type === 'password';

        input.type = showPassword ? 'text' : 'password';
        toggle.textContent = letterText(showPassword ? 'Hide' : 'Show');
        toggle.setAttribute('aria-label', letterText(showPassword ? 'Hide password' : 'Show password'));
    });
});

document.querySelectorAll('[data-organization-switcher]').forEach((switcher) => {
    const trigger = switcher.querySelector('[data-organization-switcher-trigger]');
    const menu = switcher.querySelector('[data-organization-switcher-menu]');
    const backdrop = switcher.querySelector('[data-organization-switcher-backdrop]');
    const closeButton = switcher.querySelector('[data-organization-switcher-close]');
    const search = switcher.querySelector('[data-organization-switcher-search]');
    const options = [...switcher.querySelectorAll('[data-organization-switcher-option]')];
    const emptyState = switcher.querySelector('[data-organization-switcher-empty]');

    if (!(trigger instanceof HTMLButtonElement) || !(menu instanceof HTMLElement)) {
        console.error('Organization switcher is missing its trigger or menu.');

        return;
    }

    document.body.append(menu);
    if (backdrop instanceof HTMLElement) {
        document.body.append(backdrop);
    }

    const setOpen = (open) => {
        menu.hidden = !open;
        if (backdrop instanceof HTMLElement) {
            backdrop.hidden = !open;
        }
        trigger.setAttribute('aria-expanded', String(open));
        switcher.classList.toggle('is-open', open);
        switcher.closest('.mobile-app-header')?.classList.toggle('has-organization-switcher-open', open);
    };

    trigger.addEventListener('click', () => {
        setOpen(menu.hidden);
        if (!menu.hidden) {
            (search instanceof HTMLInputElement ? search : menu.querySelector('button'))?.focus();
        }
    });

    closeButton?.addEventListener('click', () => {
        setOpen(false);
        trigger.focus();
    });

    backdrop?.addEventListener('click', () => {
        setOpen(false);
        trigger.focus();
    });

    document.addEventListener('click', (event) => {
        if (
            event.target instanceof Node
            && !switcher.contains(event.target)
            && !menu.contains(event.target)
            && !menu.hidden
        ) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !menu.hidden) {
            setOpen(false);
            trigger.focus();
        }
    });

    search?.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        let visibleOptions = 0;

        options.forEach((option) => {
            const matches = option.dataset.organizationName?.includes(query) ?? false;
            option.hidden = !matches;
            visibleOptions += Number(matches);
        });

        if (emptyState instanceof HTMLElement) {
            emptyState.hidden = visibleOptions > 0;
        }
    });
});

document.querySelectorAll('[data-member-subsidiary]').forEach((subsidiarySelect) => {
    const form = subsidiarySelect.closest('form');

    if (!(subsidiarySelect instanceof HTMLSelectElement) || !form) {
        return;
    }

    const scopedSelects = form.querySelectorAll('[data-subsidiary-select]');
    const updateScopedOptions = () => {
        scopedSelects.forEach((select) => {
            if (!(select instanceof HTMLSelectElement)) {
                return;
            }

            [...select.options].forEach((option) => {
                if (!option.hasAttribute('data-subsidiary')) {
                    return;
                }

                const isInScope = option.dataset.subsidiary === ''
                    || option.dataset.subsidiary === subsidiarySelect.value;
                option.hidden = !isInScope;
                option.disabled = !isInScope;

                if (!isInScope && option.selected) {
                    select.value = '';
                }
            });
        });
    };

    subsidiarySelect.addEventListener('change', updateScopedOptions);
    updateScopedOptions();
});

document.querySelectorAll('[data-recipient-data-url]').forEach((form) => {
    const recipientSelect = form.querySelector('select[name="field_values[recipient_name]"]');
    const feedback = form.querySelector('[data-recipient-data-feedback]');
    const fields = [...form.querySelectorAll('[data-member-data-field]')];

    if (!(recipientSelect instanceof HTMLSelectElement)
        || !(feedback instanceof HTMLElement)
        || fields.length === 0) {
        console.error('Recipient data fields are missing required form controls.');
        return;
    }

    let activeRequest = 0;
    const loadRecipientData = async () => {
        const requestNumber = ++activeRequest;
        fields.forEach((field) => {
            field.value = '';
            if (field.hasAttribute('data-recipient-data-fallback')) {
                field.readOnly = false;
            }
        });
        feedback.hidden = true;
        feedback.textContent = '';

        if (!recipientSelect.value) {
            return;
        }

        const url = new URL(form.dataset.recipientDataUrl, window.location.origin);
        url.searchParams.set('template_version_id', form.dataset.templateVersionId ?? '');
        url.searchParams.set('recipient_membership_id', recipientSelect.value);

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message ?? `Request failed with status ${response.status}.`);
            }
            if (requestNumber !== activeRequest) {
                return;
            }

            fields.forEach((field) => {
                const value = payload.values?.[field.dataset.memberDataField];
                field.value = typeof value === 'string' ? value : '';
                if (field.hasAttribute('data-recipient-data-fallback')) {
                    field.readOnly = field.value !== '';
                }
            });
            form.dispatchEvent(new Event('input'));
        } catch (error) {
            console.error('Unable to load recipient member data.', error);
            if (requestNumber === activeRequest) {
                feedback.textContent = letterText('Unable to load recipient details. Please try again.');
                feedback.hidden = false;
            }
        }
    };

    recipientSelect.addEventListener('change', loadRecipientData);
    if (recipientSelect.value) {
        loadRecipientData();
    }
});

document.querySelectorAll('[data-live-letter-preview]').forEach((form) => {
    const sources = new Map(
        [...form.querySelectorAll('[data-letter-preview-source]')]
            .map((template) => [template.dataset.letterPreviewSource, template]),
    );
    const previewPages = form.querySelector('[data-letter-preview-pages]');
    const previewStage = form.querySelector('[data-letter-preview-stage]');
    const previewSkeleton = form.querySelector('[data-letter-preview-skeleton]');
    const pageTemplate = form.querySelector('[data-letter-preview-page-template]');
    const pageCount = form.querySelector('[data-letter-preview-page-count]');
    const fieldLabels = new Map(
        [...form.querySelectorAll('.letter-request-field label[for]')]
            .map((label) => {
                const input = form.querySelector(`#${CSS.escape(label.htmlFor)}`);
                const fieldKey = input?.name.match(/^field_values\[([a-z][a-z0-9_]{0,49})\]$/)?.[1];
                return fieldKey ? [fieldKey, label.textContent.replace('*', '').trim()] : null;
            })
            .filter((entry) => entry !== null),
    );
    const formatDateForPreview = (value) => {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
        if (match === null) {
            return value;
        }

        const year = Number(match[1]);
        const month = Number(match[2]);
        const day = Number(match[3]);
        const date = new Date(Date.UTC(year, month - 1, day));
        if (date.getUTCFullYear() !== year
            || date.getUTCMonth() !== month - 1
            || date.getUTCDate() !== day) {
            return value;
        }

        const monthName = new Intl.DateTimeFormat(form.dataset.letterPreviewLocale || 'en', {
            month: 'long',
            timeZone: 'UTC',
        }).format(date);

        return `${day} ${monthName} ${year}`;
    };

    if (sources.size !== 3
        || !(previewPages instanceof HTMLElement)
        || !(previewStage instanceof HTMLElement)
        || !(previewSkeleton instanceof HTMLElement)
        || !(pageTemplate instanceof HTMLTemplateElement)
        || !(pageCount instanceof HTMLElement)) {
        console.error('The letter preview is missing a template section.');
        return;
    }

    let previewRenderVersion = 0;
    let lastPreviewWidth = 0;

    const replacePlaceholders = (content, values) => {
        const textNodes = document.createTreeWalker(content, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (textNodes.nextNode()) {
            nodes.push(textNodes.currentNode);
        }

        nodes.forEach((textNode) => {
            const text = textNode.textContent ?? '';
            const placeholderPattern = /\{\{\s*([a-z][a-z0-9_]{0,49})\s*\}\}/g;
            let match;
            let lastIndex = 0;
            const replacement = document.createDocumentFragment();
            while ((match = placeholderPattern.exec(text)) !== null) {
                replacement.append(document.createTextNode(text.slice(lastIndex, match.index)));
                const value = values.get(match[1]) ?? '';
                const placeholder = document.createElement('span');
                placeholder.className = 'letter-request-preview-value';
                placeholder.textContent = value
                    || (match[1] === 'reference_number' ? form.dataset.referencePreviewValue : null)
                    || fieldLabels.get(match[1])
                    || match[1];
                placeholder.classList.toggle('is-empty', !value);
                replacement.append(placeholder);
                lastIndex = placeholderPattern.lastIndex;
            }

            if (lastIndex > 0) {
                replacement.append(document.createTextNode(text.slice(lastIndex)));
                textNode.replaceWith(replacement);
            }
        });

        return content;
    };

    const createTextFragment = (source, textNodes, start, end) => {
        if (source.nodeType === Node.TEXT_NODE) {
            return document.createTextNode((source.textContent ?? '').slice(start, end));
        }

        const findTextPosition = (target) => {
            let offset = 0;
            for (const textNode of textNodes) {
                const length = textNode.textContent?.length ?? 0;
                if (target <= offset + length) {
                    return { node: textNode, offset: target - offset };
                }
                offset += length;
            }

            const lastNode = textNodes[textNodes.length - 1];
            return { node: lastNode, offset: lastNode.textContent?.length ?? 0 };
        };
        const range = document.createRange();
        const rangeStart = findTextPosition(start);
        const rangeEnd = findTextPosition(end);
        range.setStart(rangeStart.node, rangeStart.offset);
        range.setEnd(rangeEnd.node, rangeEnd.offset);

        const wrapper = source.cloneNode(false);
        const fragment = range.cloneContents();
        const startingListItem = rangeStart.node.parentElement?.closest('li');
        if (start > 0 && startingListItem instanceof HTMLLIElement
            && startingListItem.hasAttribute('data-letter-list-number')) {
            const continuation = [...fragment.querySelectorAll('li[data-letter-list-number]')]
                .find((item) => item.getAttribute('data-letter-list-number')
                    === startingListItem.getAttribute('data-letter-list-number'));
            continuation?.setAttribute('data-letter-list-continuation', 'true');
        }
        wrapper.append(fragment);

        return wrapper;
    };

    const getTextNodes = (source) => {
        if (source.nodeType === Node.TEXT_NODE) {
            return [source];
        }

        const walker = document.createTreeWalker(source, NodeFilter.SHOW_TEXT);
        const textNodes = [];
        while (walker.nextNode()) {
            textNodes.push(walker.currentNode);
        }

        return textNodes;
    };

    const scalePreviewTypography = (container, scale, normalizeBodyLineHeight = false) => {
        const elements = [container, ...container.querySelectorAll('[style]')];
        elements.forEach((element) => {
            if (!(element instanceof HTMLElement)) {
                return;
            }

            const fontSize = /^(-?\d+(?:\.\d+)?)(pt|px)$/i.exec(
                element.style.getPropertyValue('font-size').trim(),
            );
            if (fontSize !== null) {
                element.style.setProperty(
                    'font-size',
                    `${Number((Number(fontSize[1]) * scale).toFixed(4))}${fontSize[2]}`,
                );
            }

            const lineHeight = element.style.getPropertyValue('line-height').trim();
            if (normalizeBodyLineHeight && /^(?:1(?:\.15|\.5)?|2)$/i.test(lineHeight)) {
                element.style.setProperty(
                    'line-height',
                    Number((Number(lineHeight) / 1.28).toFixed(4)).toString(),
                );
                return;
            }

            const sizedLineHeight = /^(-?\d+(?:\.\d+)?)(pt|px)$/i.exec(lineHeight);
            if (sizedLineHeight !== null) {
                element.style.setProperty(
                    'line-height',
                    `${Number((Number(sizedLineHeight[1]) * scale).toFixed(4))}${sizedLineHeight[2]}`,
                );
            }
        });
    };

    const updatePageLayout = (page) => {
        const header = page.querySelector('[data-letter-preview-section="header"]');
        const footer = page.querySelector('[data-letter-preview-section="footer"]');
        if (!(header instanceof HTMLElement) || !(footer instanceof HTMLElement)) {
            console.error('A4 preview page is missing a header or footer.');
            return;
        }

        const pageBounds = page.getBoundingClientRect();
        const millimetersToPixels = pageBounds.height / 297;
        const defaultMargin = millimetersToPixels * 22;
        const sectionGap = millimetersToPixels * 6;
        const headerSpace = header.innerHTML.trim() === ''
            ? defaultMargin
            : Math.max(defaultMargin, header.getBoundingClientRect().height + sectionGap);
        const footerSpace = footer.innerHTML.trim() === ''
            ? defaultMargin
            : Math.max(defaultMargin, footer.getBoundingClientRect().height + sectionGap);

        page.style.setProperty('--template-body-top', `${headerSpace}px`);
        page.style.setProperty('--template-body-bottom', `${footerSpace}px`);
    };

    const renderPreview = async () => {
        const renderVersion = ++previewRenderVersion;
        previewPages.replaceChildren();
        previewSkeleton.hidden = false;
        previewStage.setAttribute('aria-busy', 'true');
        const values = new Map();
        form.querySelectorAll('[name^="field_values["]').forEach((field) => {
            const fieldKey = field.name.match(/^field_values\[([a-z][a-z0-9_]{0,49})\]$/)?.[1];
            if (!fieldKey) {
                return;
            }

            if (fieldKey === 'recipient_name' && field instanceof HTMLSelectElement) {
                values.set(fieldKey, field.selectedOptions[0]?.dataset.previewName ?? '');
                return;
            }

            if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
                const value = field.value.trim();
                values.set(fieldKey, field instanceof HTMLInputElement && field.type === 'date'
                    ? formatDateForPreview(value)
                    : value);
            }
        });

        const sections = new Map();
        sources.forEach((source, sectionName) => {
            if (!(source instanceof HTMLTemplateElement)) {
                console.error('The letter preview template section is unavailable.');
                return;
            }

            sections.set(sectionName, replacePlaceholders(source.content.cloneNode(true), values));
        });

        const artworkImages = [...sections.values()]
            .flatMap((section) => [...section.querySelectorAll('img')]);
        try {
            await Promise.all(artworkImages.map((image) => image.decode()));
        } catch (error) {
            if (renderVersion === previewRenderVersion) {
                console.error('Letter preview artwork could not be decoded.', error);
            }

            return;
        }
        if (renderVersion !== previewRenderVersion) {
            return;
        }

        const previewWidth = previewPages.getBoundingClientRect().width;
        const previewScale = previewWidth > 0
            ? Math.min(1, previewWidth / (210 * 96 / 25.4))
            : 1;
        scalePreviewTypography(sections.get('header'), previewScale);
        scalePreviewTypography(sections.get('body'), previewScale, true);
        scalePreviewTypography(sections.get('footer'), previewScale);

        let pageNumber = 0;
        const createPage = () => {
            pageNumber += 1;
            const content = pageTemplate.content.cloneNode(true);
            const page = content.querySelector('[data-letter-preview-page]');
            const header = content.querySelector('[data-letter-preview-section="header"]');
            const body = content.querySelector('[data-letter-preview-section="body"]');
            const footer = content.querySelector('[data-letter-preview-section="footer"]');
            if (!(page instanceof HTMLElement)
                || !(header instanceof HTMLElement)
                || !(body instanceof HTMLElement)
                || !(footer instanceof HTMLElement)) {
                console.error('A4 preview page is missing a content section.');
                return null;
            }

            const headerContent = sections.get('header');
            const footerContent = sections.get('footer');
            if (!(headerContent instanceof DocumentFragment) || !(footerContent instanceof DocumentFragment)) {
                console.error('The letter preview is missing header or footer content.');
                return null;
            }

            page.setAttribute('aria-label', letterText('Letter preview, page :page').replace(':page', String(pageNumber)));
            page.classList.toggle('has-header', headerContent.textContent?.trim() !== '' || headerContent.querySelector('img') !== null);
            page.classList.toggle('has-footer', footerContent.textContent?.trim() !== '' || footerContent.querySelector('img') !== null);
            page.classList.toggle(
                'has-header-artwork',
                headerContent.querySelector('img[data-template-artwork="header"]') !== null,
            );
            page.classList.toggle(
                'has-footer-artwork',
                footerContent.querySelector('img[data-template-artwork="footer"]') !== null,
            );
            header.replaceChildren(headerContent.cloneNode(true));
            footer.replaceChildren(footerContent.cloneNode(true));
            previewPages.append(page);
            updatePageLayout(page);

            return { page, body };
        };

        let currentPage = createPage();
        if (currentPage === null) {
            return;
        }

        const createNextPage = () => {
            const nextPage = createPage();
            if (nextPage !== null) {
                nextPage.page.style.setProperty(
                    '--template-body-top',
                    currentPage.page.style.getPropertyValue('--template-body-top'),
                );
                nextPage.page.style.setProperty(
                    '--template-body-bottom',
                    currentPage.page.style.getPropertyValue('--template-body-bottom'),
                );
                currentPage = nextPage;
            }

            return currentPage;
        };

        const wrapNode = (node, wrappers) => {
            let wrappedNode = node;
            [...wrappers].reverse().forEach((wrapper) => {
                const parent = wrapper.cloneNode(false);
                parent.append(wrappedNode);
                wrappedNode = parent;
            });

            return wrappedNode;
        };

        const paginateTextNode = (source, startPage, wrappers) => {
            const textNodes = getTextNodes(source);
            const fullText = source.textContent ?? '';
            let offset = 0;
            let activePage = startPage;

            while (offset < fullText.length) {
                const body = activePage.body;
                let low = offset + 1;
                let high = fullText.length;
                let bestFit = offset;

                while (low <= high) {
                    const end = Math.floor((low + high) / 2);
                    const candidate = wrapNode(
                        createTextFragment(source, textNodes, offset, end),
                        wrappers,
                    );
                    body.append(candidate);
                    const fits = body.scrollHeight <= body.clientHeight + 1;
                    candidate.remove();
                    if (fits) {
                        bestFit = end;
                        low = end + 1;
                    } else {
                        high = end - 1;
                    }
                }

                if (bestFit === offset) {
                    if (body.childNodes.length > 0) {
                        activePage = createNextPage();
                        continue;
                    }
                    bestFit = Math.min(fullText.length, offset + 1);
                } else if (bestFit < fullText.length) {
                    let wordBoundary = bestFit;
                    while (wordBoundary > offset
                        && !/\s/.test(fullText[wordBoundary - 1])
                        && !(/[.!?]/.test(fullText[wordBoundary - 1])
                            && fullText[wordBoundary] !== undefined
                            && !/\s/.test(fullText[wordBoundary]))) {
                        wordBoundary -= 1;
                    }
                    if (wordBoundary > offset) {
                        bestFit = wordBoundary;
                    }
                }

                body.append(wrapNode(
                    createTextFragment(source, textNodes, offset, bestFit),
                    wrappers,
                ));
                offset = bestFit;
                if (offset < fullText.length) {
                    activePage = createNextPage();
                }
            }

            return activePage;
        };

        const bodyContent = sections.get('body');
        if (!(bodyContent instanceof DocumentFragment)) {
            console.error('The letter preview is missing body content.');
            return;
        }
        const blockTags = new Set(['div', 'p', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'table', 'blockquote', 'hr']);
        const appendNodeToPages = (sourceNode, wrappers = []) => {
            if (sourceNode instanceof HTMLElement
                && sourceNode.tagName.toLowerCase() === 'div'
                && [...sourceNode.children].some((child) => blockTags.has(child.tagName.toLowerCase()))) {
                [...sourceNode.childNodes].forEach((child) => {
                    appendNodeToPages(child, [...wrappers, sourceNode]);
                });
                return;
            }

            let body = currentPage.body;
            const candidate = wrapNode(sourceNode.cloneNode(true), wrappers);
            body.append(candidate);
            if (body.scrollHeight <= body.clientHeight + 1) {
                return;
            }

            candidate.remove();
            if (body.childNodes.length > 0) {
                currentPage = createNextPage();
                body = currentPage.body;
                body.append(wrapNode(sourceNode.cloneNode(true), wrappers));
                if (body.scrollHeight <= body.clientHeight + 1) {
                    return;
                }
                body.replaceChildren();
            }

            if (sourceNode instanceof HTMLTableElement && sourceNode.rows.length > 0) {
                const tablePage = paginateTableAcrossPages(
                    sourceNode,
                    currentPage,
                    createNextPage,
                    (page) => page.body,
                    (table, page) => {
                        const mount = wrapNode(table, wrappers);
                        page.body.append(mount);
                        return mount;
                    },
                );
                if (tablePage !== null) {
                    currentPage = tablePage;
                    return;
                }
            }

            if ((sourceNode.textContent ?? '').length > 0) {
                currentPage = paginateTextNode(sourceNode, currentPage, wrappers);
                return;
            }

            currentPage.body.append(wrapNode(sourceNode.cloneNode(true), wrappers));
        };
        [...bodyContent.childNodes].forEach((sourceNode) => appendNodeToPages(sourceNode));

        const pageText = letterText(pageNumber === 1 ? ':count A4 page' : ':count A4 pages');
        pageCount.textContent = pageText.replace(':count', String(pageNumber));
        previewSkeleton.hidden = true;
        previewStage.removeAttribute('aria-busy');
    };

    form.addEventListener('input', () => { void renderPreview(); });
    form.addEventListener('change', () => { void renderPreview(); });
    const previewResizeObserver = new ResizeObserver((entries) => {
        const width = entries[0]?.contentRect.width ?? 0;
        if (Math.abs(width - lastPreviewWidth) > 1) {
            lastPreviewWidth = width;
            void renderPreview();
        }
    });
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            void renderPreview();
            previewResizeObserver.observe(previewPages);
        });
    });
});

const fileOperationOverlay = document.querySelector('[data-file-operation-overlay]');
if (fileOperationOverlay instanceof HTMLElement) {
    const operationHeading = fileOperationOverlay.querySelector('[data-file-operation-heading]');
    const operationStatus = fileOperationOverlay.querySelector('[data-file-operation-status]');
    const operationProgress = fileOperationOverlay.querySelector('[data-file-operation-progress]');
    const operationPercent = fileOperationOverlay.querySelector('[data-file-operation-percent]');
    const errorPanel = fileOperationOverlay.querySelector('[data-file-operation-error-panel]');
    const errorMessage = fileOperationOverlay.querySelector('[data-file-operation-error]');
    const errorList = fileOperationOverlay.querySelector('[data-file-operation-error-list]');
    const closeButton = fileOperationOverlay.querySelector('[data-file-operation-close]');

    if (operationHeading instanceof HTMLElement
        && operationStatus instanceof HTMLElement
        && operationProgress instanceof HTMLProgressElement
        && operationPercent instanceof HTMLElement
        && errorPanel instanceof HTMLElement
        && errorMessage instanceof HTMLElement
        && errorList instanceof HTMLUListElement
        && closeButton instanceof HTMLButtonElement) {
        let operationActive = false;
        let previousFocus = null;
        let inertElements = [];

        const closeOperationOverlay = () => {
            fileOperationOverlay.hidden = true;
            inertElements.forEach(({ element, wasInert }) => { element.inert = wasInert; });
            inertElements = [];
            operationActive = false;
            previousFocus?.focus();
            previousFocus = null;
        };
        const showOperationError = (errors = []) => {
            operationProgress.hidden = true;
            operationPercent.hidden = true;
            operationStatus.textContent = '';
            errorMessage.textContent = errors.length > 0
                ? fileOperationOverlay.dataset.validationMessage
                : fileOperationOverlay.dataset.errorMessage;
            errorList.replaceChildren(...errors.map((message) => {
                const item = document.createElement('li');
                item.textContent = message;
                return item;
            }));
            errorList.hidden = errors.length === 0;
            errorPanel.hidden = false;
            closeButton.focus();
        };
        const downloadFilename = (disposition, fallback) => {
            const encodedName = /filename\*=UTF-8''([^;]+)/i.exec(disposition)?.[1];
            const plainName = /filename="?([^";]+)"?/i.exec(disposition)?.[1];
            let filename = encodedName ?? plainName ?? fallback;
            if (encodedName) {
                try {
                    filename = decodeURIComponent(encodedName);
                } catch (error) {
                    console.error('Unable to decode the generated file name.', error);
                }
            }

            return filename.replace(/[\u0000-\u001f\\/:*?"<>|]+/g, '_') || fallback;
        };
        const formatFileSize = (bytes) => {
            const unit = bytes >= 1024 * 1024 ? 'MB' : 'KB';
            const divisor = unit === 'MB' ? 1024 * 1024 : 1024;
            const size = new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 }).format(bytes / divisor);
            return `${size} ${unit}`;
        };

        closeButton.addEventListener('click', closeOperationOverlay);
        fileOperationOverlay.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !errorPanel.hidden) {
                event.preventDefault();
                closeOperationOverlay();
            } else if (event.key === 'Escape') {
                event.preventDefault();
            }
        });

        const runFileOperation = async (source, request, form = null, focusTarget = source) => {
            if (operationActive) {
                return;
            }

            operationActive = true;
            previousFocus = focusTarget instanceof HTMLElement ? focusTarget : null;
            operationHeading.textContent = source.dataset.fileOperationTitle ?? '';
            operationStatus.textContent = source.dataset.fileOperationMessage ?? '';
            operationProgress.hidden = false;
            operationProgress.removeAttribute('value');
            operationPercent.hidden = false;
            operationPercent.textContent = '';
            errorPanel.hidden = true;
            errorMessage.textContent = '';
            errorList.replaceChildren();
            errorList.hidden = true;
            fileOperationOverlay.hidden = false;
            inertElements = [...document.body.children]
                .filter((element) => element !== fileOperationOverlay)
                .map((element) => ({ element, wasInert: element.inert }));
            inertElements.forEach(({ element }) => { element.inert = true; });
            fileOperationOverlay.focus();

            const submitButtons = form
                ? [...form.querySelectorAll('button[type="submit"]')]
                : [];
            const submitButtonStates = submitButtons.map((button) => button.disabled);
            if (form) {
                form.setAttribute('aria-busy', 'true');
                submitButtons.forEach((button) => { button.disabled = true; });
            }

            try {
                const response = await request();
                const contentType = response.headers.get('content-type')?.toLowerCase() ?? '';
                if (!response.ok || contentType.includes('application/json')) {
                    let validationErrors = [];
                    if (contentType.includes('application/json')) {
                        let responseData = null;
                        try {
                            responseData = await response.json();
                        } catch (error) {
                            console.error('Unable to read the file operation response.', error);
                        }
                        if (responseData?.errors && typeof responseData.errors === 'object') {
                            validationErrors = Object.values(responseData.errors)
                                .flat()
                                .filter((message) => typeof message === 'string');
                        }
                    }

                    const error = new Error(`File operation failed with status ${response.status}.`);
                    error.validationErrors = validationErrors;
                    throw error;
                }

                const disposition = response.headers.get('content-disposition') ?? '';
                const isDownload = /attachment/i.test(disposition)
                    || contentType.includes('application/pdf')
                    || contentType.includes('application/octet-stream');
                if (!isDownload) {
                    throw new Error('The server response did not contain a downloadable file.');
                }

                operationStatus.textContent = fileOperationOverlay.dataset.receivingMessage ?? '';
                const contentLength = Number(response.headers.get('content-length'));
                const hasContentLength = Number.isFinite(contentLength) && contentLength > 0;
                if (hasContentLength) {
                    operationProgress.value = 0;
                    operationPercent.textContent = '0%';
                }

                const chunks = [];
                let bytesReceived = 0;
                const reader = response.body?.getReader();
                if (reader) {
                    while (true) {
                        const { value, done } = await reader.read();
                        if (done) {
                            break;
                        }

                        chunks.push(value);
                        bytesReceived += value.byteLength;
                        if (hasContentLength) {
                            const percent = Math.min(100, Math.round(bytesReceived / contentLength * 100));
                            operationProgress.value = percent;
                            operationPercent.textContent = `${percent}%`;
                        }
                    }
                } else {
                    chunks.push(await response.blob());
                }

                operationProgress.value = 100;
                operationPercent.textContent = '100%';
                const blob = new Blob(chunks, { type: contentType || 'application/octet-stream' });
                const fallbackName = source.dataset.fileOperationFilename ?? 'generated-letter.pdf';
                const anchor = document.createElement('a');
                const objectUrl = URL.createObjectURL(blob);
                anchor.href = objectUrl;
                anchor.download = downloadFilename(disposition, fallbackName);
                anchor.hidden = true;
                document.body.append(anchor);
                anchor.click();
                anchor.remove();
                window.setTimeout(() => URL.revokeObjectURL(objectUrl), 60_000);

                operationStatus.textContent = fileOperationOverlay.dataset.successMessage ?? '';
                window.setTimeout(closeOperationOverlay, 700);
            } catch (error) {
                console.error('Unable to complete the generated file operation.', error);
                showOperationError(Array.isArray(error?.validationErrors) ? error.validationErrors : []);
            } finally {
                if (form) {
                    form.removeAttribute('aria-busy');
                    submitButtons.forEach((button, index) => {
                        button.disabled = submitButtonStates[index];
                    });
                }
            }
        };

        document.querySelectorAll('[data-file-operation-link]').forEach((link) => {
            if (!(link instanceof HTMLAnchorElement)) {
                return;
            }

            link.addEventListener('click', (event) => {
                if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
                    || event.shiftKey || event.altKey || link.target === '_blank') {
                    return;
                }

                event.preventDefault();
                void runFileOperation(link, () => fetch(link.href, {
                    headers: {
                        Accept: 'application/json, application/pdf, application/octet-stream',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                }));
            });
        });

        document.querySelectorAll('[data-file-operation-form]').forEach((form) => {
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            form.addEventListener('submit', (event) => {
                event.preventDefault();
                const focusTarget = event.submitter instanceof HTMLElement ? event.submitter : form;
                void runFileOperation(form, () => fetch(form.action, {
                    method: form.method.toUpperCase(),
                    headers: {
                        Accept: 'application/json, application/pdf, application/octet-stream',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                }), form, focusTarget);
            });
        });
    }
}

const setSlideOverUrl = (dialog, open) => {
    const key = dialog.dataset.urlKey;
    const value = dialog.dataset.urlValue;

    if (!key || !value) {
        return;
    }

    const url = new URL(window.location.href);

    if (open) {
        url.searchParams.set(key, value);
    } else if (url.searchParams.get(key) === value) {
        url.searchParams.delete(key);
        dialog.dataset.urlCleanup
            ?.split(',')
            .map((item) => item.trim())
            .filter(Boolean)
            .forEach((item) => url.searchParams.delete(item));
    }

    window.history.replaceState({}, '', url);
};

const openSlideOver = (dialog) => {
    if (!dialog.open) {
        dialog.showModal();
    }

    dialog.dataset.open = 'true';
    setSlideOverUrl(dialog, true);

    window.requestAnimationFrame(() => {
        dialog.classList.add('is-visible');
        const focusTarget = dialog.querySelector(
            '[autofocus], .slide-over-content input:not([type="hidden"]), .slide-over-content select, .slide-over-content textarea, .slide-over-content a, .slide-over-content button',
        );
        focusTarget?.focus({ preventScroll: true });
    });
};

document.querySelectorAll('[data-slide-over]').forEach((dialog) => {
    dialog.querySelectorAll('[data-slide-over-close]').forEach((button) => {
        button.addEventListener('click', () => dialog.close());
    });

    dialog.addEventListener('close', () => {
        dialog.classList.remove('is-visible');
        dialog.dataset.open = 'false';
        setSlideOverUrl(dialog, false);
    });

    if (dialog.dataset.open === 'true') {
        openSlideOver(dialog);
    }
});

document.querySelectorAll('[data-slide-over-open]').forEach((trigger) => {
    trigger.addEventListener('click', (event) => {
        const dialog = document.getElementById(trigger.dataset.slideOverOpen);

        if (!(dialog instanceof HTMLDialogElement)) {
            console.error(`Slide-over panel "${trigger.dataset.slideOverOpen}" was not found.`);

            return;
        }

        event.preventDefault();
        openSlideOver(dialog);
    });
});

const slugify = (value) => value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

document.querySelectorAll('[data-slug-source]').forEach((source) => {
    const target = document.getElementById(source.dataset.slugSource);

    if (!(source instanceof HTMLInputElement) || !(target instanceof HTMLInputElement)) {
        return;
    }

    let manuallyEdited = target.value !== '';
    const updateSlug = () => {
        if (!manuallyEdited) {
            const slug = slugify(source.value);
            const maxLength = Number.parseInt(target.dataset.slugMax ?? '', 10);
            target.value = Number.isInteger(maxLength) && maxLength > 0
                ? slug.slice(0, maxLength).replace(/-+$/g, '')
                : slug;
        }
    };
    updateSlug();
    source.addEventListener('input', updateSlug);
    target.addEventListener('input', () => {
        manuallyEdited = target.value !== slugify(source.value);
    });
});

document.querySelectorAll('[data-setup-wizard]').forEach((form) => {
    const panels = [...form.querySelectorAll('[data-wizard-step]')];
    const dialog = form.closest('[data-slide-over]');

    if (!panels.length || !dialog) {
        return;
    }

    const progress = [...form.querySelectorAll('[data-wizard-progress]')];
    const previousButton = dialog.querySelector('[data-wizard-prev]');
    const nextButton = dialog.querySelector('[data-wizard-next]');
    const submitButton = dialog.querySelector('[data-wizard-submit]');
    let currentStep = Math.min(
        panels.length,
        Math.max(1, Number.parseInt(form.dataset.initialStep ?? '1', 10)),
    );

    const renderStep = () => {
        panels.forEach((panel, index) => {
            panel.hidden = index + 1 !== currentStep;
        });
        progress.forEach((item, index) => {
            item.dataset.active = index + 1 === currentStep ? 'true' : 'false';
            item.dataset.complete = index + 1 < currentStep ? 'true' : 'false';
            if (index + 1 === currentStep) {
                item.setAttribute('aria-current', 'step');
            } else {
                item.removeAttribute('aria-current');
            }
        });
        if (previousButton) {
            previousButton.hidden = currentStep === 1;
        }
        if (nextButton) {
            nextButton.hidden = currentStep === panels.length;
        }
        if (submitButton) {
            submitButton.hidden = currentStep !== panels.length;
        }
    };

    nextButton?.addEventListener('click', () => {
        const panel = panels[currentStep - 1];
        const invalidField = [...panel.querySelectorAll('input[required], select[required], textarea[required]')]
            .find((field) => !field.checkValidity());
        if (invalidField) {
            invalidField.reportValidity();
            return;
        }

        const stateError = panel.querySelector('[data-state-error]');
        if (stateError) {
            const stateSelected = panel.querySelector('input[name="state_codes[]"]:checked');
            stateError.hidden = Boolean(stateSelected);
            if (!stateSelected) {
                panel.querySelector('input[name="state_codes[]"]')?.focus();
                return;
            }
        }

        currentStep = Math.min(panels.length, currentStep + 1);
        renderStep();
    });

    previousButton?.addEventListener('click', () => {
        currentStep = Math.max(1, currentStep - 1);
        renderStep();
    });

    renderStep();
});

document.querySelectorAll('[data-toast]').forEach((toast) => {
    let dismissTimeout;
    let dismissed = false;

    const clearDismissTimeout = () => {
        window.clearTimeout(dismissTimeout);
        dismissTimeout = undefined;
    };
    const dismiss = () => {
        if (dismissed) {
            return;
        }

        dismissed = true;
        clearDismissTimeout();
        toast.classList.add('is-dismissed');
        window.setTimeout(() => {
            const region = toast.parentElement;
            toast.remove();
            if (region?.classList.contains('toast-region') && !region.querySelector('[data-toast]')) {
                region.remove();
            }
        }, 180);
    };
    const scheduleDismiss = () => {
        clearDismissTimeout();
        if (!dismissed && toast.dataset.toastPersistent !== 'true') {
            dismissTimeout = window.setTimeout(dismiss, 7000);
        }
    };

    toast.querySelector('[data-toast-dismiss]')?.addEventListener('click', dismiss);
    toast.addEventListener('mouseenter', clearDismissTimeout);
    toast.addEventListener('mouseleave', scheduleDismiss);
    toast.addEventListener('focusin', clearDismissTimeout);
    toast.addEventListener('focusout', (event) => {
        if (!(event.relatedTarget instanceof Node) || !toast.contains(event.relatedTarget)) {
            scheduleDismiss();
        }
    });
    scheduleDismiss();
});
