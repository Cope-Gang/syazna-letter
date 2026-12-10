import './letter-template-builder.js';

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
            });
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
