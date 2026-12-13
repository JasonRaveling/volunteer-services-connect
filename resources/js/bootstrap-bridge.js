// TRANSITIONAL (Tailwind migration, remove in phase 5 with Bootstrap itself).
// Lets the framework-free modules drive the Bootstrap modals that are still in the
// views until they become <dialog>s: Bootstrap's "shown" becomes our `dialog:open`,
// and our closeDialog() on a non-<dialog> asks Bootstrap to hide it.
document.addEventListener('shown.bs.modal', (event) => {
    event.target.dispatchEvent(new CustomEvent('dialog:open'));
});

document.addEventListener('dialog:request-close', (event) => {
    window.bootstrap?.Modal.getInstance(event.target)?.hide();
});

// copy-buttons.js marks the button with data-state="copied|failed"; until the copy
// buttons are Tailwind components, show that with the old Bootstrap button colours.
const COPY_STATE_CLASSES = { copied: 'btn-success', failed: 'btn-danger' };

new MutationObserver((records) => {
    records.forEach(({ target: button }) => {
        if (!button.classList.contains('btn')) return;
        const variant = COPY_STATE_CLASSES[button.dataset.state];
        if (variant) {
            if (button.classList.replace('btn-outline-secondary', variant)) button.dataset.bridgeOutline = '';
            else button.classList.add(variant);
        } else {
            button.classList.remove(...Object.values(COPY_STATE_CLASSES));
            if ('bridgeOutline' in button.dataset) {
                button.classList.add('btn-outline-secondary');
                delete button.dataset.bridgeOutline;
            }
        }
    });
}).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: ['data-state'] });
