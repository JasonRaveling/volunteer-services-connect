// Inline "add congregation" from the volunteer form: POSTs to congregations.store
// and injects the new option into the congregation <select> without a page reload.
(() => {
    'use strict';

    const init = () => {
        const modalEl = document.getElementById('congregation-quick-add');
        if (!modalEl) return;

        const select = document.getElementById('congregation_id');
        const nameInput = document.getElementById('quick-cong-name');
        const emailInput = document.getElementById('quick-cong-email');
        const errorEl = modalEl.querySelector('[data-quick-add-error]');
        const saveBtn = modalEl.querySelector('[data-quick-add-save]');
        const url = modalEl.dataset.url;
        const token = document.querySelector('meta[name="csrf-token"]')?.content;

        saveBtn?.addEventListener('click', async () => {
            errorEl.textContent = '';
            const name = nameInput.value.trim();
            if (!name) {
                errorEl.textContent = 'Name is required.';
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
                    errorEl.textContent = data.message || 'Could not add congregation.';
                    return;
                }

                const congregation = await res.json();
                select?.add(new Option(congregation.name, congregation.id, true, true));
                nameInput.value = '';
                emailInput.value = '';
                window.bootstrap?.Modal.getInstance(modalEl)?.hide();
            } catch (e) {
                errorEl.textContent = 'Network error — please try again.';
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
