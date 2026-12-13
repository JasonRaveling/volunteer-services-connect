// Modal dialogs on the native <dialog> element (T-032 §4, T-033 Part 3 #14).
// Styling-agnostic: state is the dialog's own `open` attribute, nothing else.
//
// Markup:
//   <button type="button" data-dialog-open="about" aria-haspopup="dialog">About</button>
//   <dialog id="about" aria-labelledby="about-title">
//     <h2 id="about-title" tabindex="-1" autofocus>About</h2>
//     <button type="button" data-dialog-close aria-label="Close dialog">…</button>
//   </dialog>
//
// showModal() gives us the top layer, an inert page behind, Esc (the `cancel` event)
// and focus on the [autofocus] element. We add what browsers don't do reliably:
// focus back on the opener (older Safari), backdrop click to close (`closedby` isn't
// in Safari), and a scroll lock on the page behind.
//
// Events on the <dialog>: `dialog:open` after it opens; the native `close` after it closes.

const openers = new WeakMap();
let scrollLocks = 0;
let savedOverflow = '';

// CSSOM writes are allowed by our CSP (only inline style *attributes* in markup matter).
const lockScroll = () => {
    if (scrollLocks++ === 0) {
        savedOverflow = document.documentElement.style.overflow;
        document.documentElement.style.overflow = 'hidden';
    }
};

const unlockScroll = () => {
    if (scrollLocks > 0 && --scrollLocks === 0) {
        document.documentElement.style.overflow = savedOverflow;
    }
};

const onClose = (event) => {
    const dialog = event.currentTarget;
    unlockScroll();

    const opener = openers.get(dialog);
    openers.delete(dialog);
    // Only if focus would otherwise be lost (don't steal it from wherever the user went).
    if (opener?.isConnected && (document.activeElement === document.body || dialog.contains(document.activeElement))) {
        opener.focus();
    }
};

export function openDialog(dialog, opener = document.activeElement) {
    if (!(dialog instanceof HTMLDialogElement) || dialog.open) return;

    openers.set(dialog, opener instanceof HTMLElement ? opener : null);
    dialog.addEventListener('close', onClose, { once: true });
    dialog.showModal();
    lockScroll();

    // Browsers focus [autofocus] or the first focusable element. If neither exists
    // (e.g. only text), focus the dialog itself so screen readers start inside it.
    if (!dialog.contains(document.activeElement)) {
        const target = dialog.querySelector('[autofocus]');
        if (target) target.focus();
        else {
            if (!dialog.hasAttribute('tabindex')) dialog.setAttribute('tabindex', '-1');
            dialog.focus();
        }
    }

    dialog.dispatchEvent(new CustomEvent('dialog:open', { detail: { opener } }));
}

export function closeDialog(dialog, returnValue) {
    if (dialog instanceof HTMLDialogElement) {
        if (dialog.open) dialog.close(returnValue);
        return;
    }
    // Not a <dialog> yet (a Bootstrap modal during the migration): ask whoever manages it.
    dialog?.dispatchEvent(new CustomEvent('dialog:request-close', { bubbles: true }));
}

// Backdrop click: the click lands on the <dialog> element itself, outside its box.
// Ignore drags that started inside (e.g. selecting text and releasing outside).
let pressedInside = false;

document.addEventListener('pointerdown', (event) => {
    const dialog = event.target.closest?.('dialog[open]');
    pressedInside = Boolean(dialog) && !isOutside(dialog, event);
});

const isOutside = (dialog, event) => {
    if (event.target !== dialog) return false;
    const box = dialog.getBoundingClientRect();
    return event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
};

document.addEventListener('click', (event) => {
    const openButton = event.target.closest?.('[data-dialog-open]');
    if (openButton) {
        const dialog = document.getElementById(openButton.dataset.dialogOpen);
        if (dialog instanceof HTMLDialogElement) {
            event.preventDefault();
            openDialog(dialog, openButton);
        }
        return;
    }

    const closeButton = event.target.closest?.('[data-dialog-close]');
    if (closeButton) {
        const dialog = closeButton.closest('dialog');
        if (dialog) {
            event.preventDefault();
            closeDialog(dialog, closeButton.value || undefined);
        }
        return;
    }

    const dialog = event.target.closest?.('dialog[open]');
    // A keyboard "click" (Enter/Space) has no coordinates (detail 0): never a backdrop click.
    if (dialog && event.detail > 0 && !pressedInside && isOutside(dialog, event) && !dialog.hasAttribute('data-dialog-static')) {
        closeDialog(dialog);
    }
    pressedInside = false;
});
