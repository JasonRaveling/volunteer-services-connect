// "Contacted on" forms on the Emails page (T-085 §3, T-086), for congregations and
// departments alike (partials/contact-form). Saves with fetch so the page doesn't reload;
// without JavaScript the form posts normally. A save shows "Saved" on the button for 2s, like
// the Copy buttons (data-state="saved"; the markup swaps the text and icon), and is announced
// in the shared live region (T-094). Errors, and the note that an older date didn't change
// the latest, go to the form's own status line (role=status, in the DOM from page load);
// validation errors go to the date field, which takes focus. Text is set with textContent
// only, never as HTML.
// Framework-free: state lives in data-state / aria-*; no framework class names.
import { announce, ensureAnnouncer } from './announce';

(() => {
    'use strict';

    // Same as the Copy buttons (copy-buttons.js).
    const FEEDBACK_MS = 2000;

    const MESSAGES = {
        network: "Couldn't save the contact date. Check your connection and try again.",
        expired: 'Your session has expired. Reload the page, then save the date again.',
        tooMany: 'Too many saves in a short time. Wait a minute, then try again.',
        signedOut: "You've been signed out.",
        signedOutEnd: ', then save the date.',
    };

    const notFound = (noun) => `This ${noun} no longer exists. Reload the page to see the current list.`;

    const parts = (form) => ({
        input: form.querySelector('[data-contact-input]'),
        button: form.querySelector('[data-contact-submit]'),
        status: form.querySelector('[data-contact-status]'),
        last: form.querySelector('[data-contact-last]'),
    });

    const icon = (form, name) => {
        const template = form.querySelector(`template[data-contact-icon="${name}"]`);
        return template ? template.content.cloneNode(true) : document.createTextNode('');
    };

    const setStatus = (form, kind, ...content) => {
        const { status } = parts(form);
        status.dataset.state = kind;
        status.replaceChildren(icon(form, kind === 'error' ? 'error' : 'saved'), ...content);
    };

    const clearStatus = (form) => {
        const { status } = parts(form);
        delete status.dataset.state;
        status.replaceChildren();
    };

    // The error paragraph is always in the markup (hidden until needed); its id joins
    // aria-describedby, first, only while it is shown.
    const clearError = (form) => {
        const { input } = parts(form);
        const error = form.querySelector('[data-contact-error]');
        const ids = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter((id) => id && id !== error.id);
        input.setAttribute('aria-describedby', ids.join(' '));
        input.removeAttribute('aria-invalid');
        error.hidden = true;
        error.querySelector('[data-contact-error-text]').textContent = '';
    };

    const showError = (form, message) => {
        const { input } = parts(form);
        const error = form.querySelector('[data-contact-error]');
        clearError(form);
        error.querySelector('[data-contact-error-text]').textContent = message;
        error.hidden = false;
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', [error.id, input.getAttribute('aria-describedby')].filter(Boolean).join(' '));
        input.focus();
    };

    const updateSummary = (form, last) => {
        const { last: summary } = parts(form);
        const time = document.createElement('time');
        time.dateTime = last.date_iso;
        time.textContent = last.date_label;
        summary.replaceChildren('Last contacted ', time, ` by ${last.by}.`);
    };

    const noun = (form) => form.dataset.contactNoun || 'item';

    // "Saved" on the button for FEEDBACK_MS; a new save restarts it. The button keeps its
    // accessible name ("Save contact date for …"): the markup only visually swaps the text.
    const showSaved = (button) => {
        button.dataset.state = 'saved';
        clearTimeout(button.savedTimer);
        button.savedTimer = setTimeout(() => {
            if (button.dataset.state === 'saved') delete button.dataset.state;
        }, FEEDBACK_MS);
    };

    const clearSaved = (button) => {
        clearTimeout(button.savedTimer);
        if (button.dataset.state === 'saved') delete button.dataset.state;
    };

    const save = async (form) => {
        const { button } = parts(form);
        if (button.dataset.state === 'saving') return;

        clearSaved(button);
        button.dataset.state = 'saving';
        button.setAttribute('aria-disabled', 'true');
        clearStatus(form);
        // An earlier field error may no longer apply; a new 422 shows it again.
        clearError(form);

        let response;
        try {
            response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
                credentials: 'same-origin',
            });
        } catch {
            response = null;
        }

        delete button.dataset.state;
        button.removeAttribute('aria-disabled');

        if (!response) {
            setStatus(form, 'error', MESSAGES.network);
            return;
        }

        let data = null;
        try {
            data = await response.json();
        } catch {
            data = null;
        }

        if (response.ok && data?.last) {
            updateSummary(form, data.last);
            showSaved(button);
            if (data.became_latest === false && data.message) {
                // An older date: the summary didn't change, so say why (the status line
                // announces it; no second announcement).
                setStatus(form, 'saved', data.message);
            } else {
                announce(`Contact date saved for ${form.dataset.contactName || noun(form)}.`);
            }
        } else if (response.status === 422) {
            showError(form, data?.errors?.contacted_on?.[0] || data?.message || MESSAGES.network);
        } else if (response.status === 429) {
            setStatus(form, 'error', MESSAGES.tooMany);
        } else if (response.status === 419) {
            setStatus(form, 'error', MESSAGES.expired);
        } else if (response.status === 401) {
            const link = form.querySelector('template[data-contact-sign-in]').content.cloneNode(true);
            setStatus(form, 'error', `${MESSAGES.signedOut} `, link, MESSAGES.signedOutEnd);
        } else if (response.status === 404) {
            setStatus(form, 'error', notFound(noun(form)));
        } else {
            setStatus(form, 'error', MESSAGES.network);
        }
    };

    document.addEventListener('submit', (event) => {
        const form = event.target.closest?.('[data-contact-form]');
        if (!form || !window.fetch) return;
        event.preventDefault();
        save(form);
    });

    // A new date makes the last result and any field error stale: clear them (never on a timer).
    document.addEventListener('input', (event) => {
        const form = event.target.closest?.('[data-contact-form]');
        if (form && event.target.matches('[data-contact-input]')) {
            clearStatus(form);
            clearError(form);
            // "Saved" no longer describes the date in the field.
            clearSaved(parts(form).button);
        }
    });

    // The live region must exist before the first message, or screen readers miss it.
    const init = () => {
        if (document.querySelector('[data-contact-form]')) ensureAnnouncer();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
