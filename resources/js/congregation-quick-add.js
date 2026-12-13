// Inline "add congregation" from the volunteer form: POSTs to congregations.store
// and injects the new option into the congregation <select> without a page reload.
// Works with a <dialog> (dialog.js); bootstrap-bridge.js adapts the Bootstrap modal
// that the view still uses until the migration's phase 4b.
import { closeDialog } from './dialog';
import { announce, ensureAnnouncer } from './announce';

(() => {
    'use strict';

    const init = () => {
        const modalEl = document.getElementById('congregation-quick-add');
        if (!modalEl) return;
        ensureAnnouncer();

        const select = document.getElementById('congregation_id');
        const nameInput = document.getElementById('quick-cong-name');
        const emailInput = document.getElementById('quick-cong-email');
        const errorEl = modalEl.querySelector('[data-quick-add-error]');
        const form = modalEl.querySelector('[data-quick-add-form]');
        const saveBtn = modalEl.querySelector('[data-quick-add-save]');
        const url = modalEl.dataset.url;
        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        // The error box is role="alert". Clearing it first and setting the text a
        // moment later makes screen readers announce a repeated message again.
        const showError = (message) => {
            errorEl.textContent = '';
            setTimeout(() => {
                errorEl.textContent = message;
            }, 100);
            nameInput.focus();
        };

        modalEl.addEventListener('dialog:open', () => {
            errorEl.textContent = '';
            nameInput.focus();
        });

        // A real <form> submit, so Enter in Name or Email adds the congregation.
        form?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (saveBtn.disabled) return;

            errorEl.textContent = '';
            const name = nameInput.value.trim();
            if (!name) {
                showError('Name is required.');
                return;
            }

            saveBtn.disabled = true;
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify({ name, email: emailInput.value.trim() || null }),
                });

                if (!res.ok) {
                    const data = await res.json().catch(() => ({}));
                    showError(data.message || 'Could not add congregation.');
                    return;
                }

                const congregation = await res.json();
                select?.add(new Option(congregation.name, congregation.id, true, true));
                nameInput.value = '';
                emailInput.value = '';
                closeDialog(modalEl);
                // Focus goes back to the "Add a congregation" button; say what happened.
                announce(`${congregation.name} added and selected`);
            } catch (e) {
                showError('Network error — please try again.');
            } finally {
                saveBtn.disabled = false;
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
