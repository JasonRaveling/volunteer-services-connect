// Asks "are you sure?" before submitting any form with a data-confirm attribute.
// The message is read from the attribute as plain text, so names with quotes or
// markup are shown as-is and can never be run as script (unlike an inline
// onsubmit="return confirm('…')", which broke on O'Brien and allowed injection).
(() => {
    'use strict';

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;

        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
})();
