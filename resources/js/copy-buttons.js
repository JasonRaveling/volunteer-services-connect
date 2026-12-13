// Clipboard helpers for the generated-email views.
//  - .copy-button     -> copies its section's .email-text block as rich text (HTML),
//    so colours/formatting paste into an email client (falls back to plain text).
//  - [data-copy-text] -> copies its data-copy-text value as plain text (To / Subject).
// Feedback (A-21): the button shows "Copied" (or "Copy failed") as visible text, not
// colour alone, and one shared polite live region announces e.g. "Subject copied".
(() => {
    'use strict';

    const FEEDBACK_MS = 2000;
    const FAILED = "Couldn't copy. Select the text and press Ctrl+C (⌘C on Mac).";
    let region;

    // Created once at start-up (before any message), so screen readers pick up changes.
    const liveRegion = () => {
        if (!region) {
            region = document.createElement('div');
            region.className = 'visually-hidden';
            region.setAttribute('role', 'status');
            region.setAttribute('aria-live', 'polite');
            region.dataset.copyLive = '';
            document.body.append(region);
        }
        return region;
    };

    const announce = (message) => {
        const el = liveRegion();
        // Clear first so the same message twice in a row is announced again.
        el.textContent = '';
        setTimeout(() => { el.textContent = message; }, 50);
    };

    // "Copy subject" -> "Subject copied"; falls back to a generic message.
    const copiedMessage = (button) => {
        const what = (button.getAttribute('aria-label') || '').replace(/^Copy\s+/i, '').trim();
        return what ? `${what.charAt(0).toUpperCase()}${what.slice(1)} copied` : 'Copied';
    };

    // Visible text next to the icon. aria-hidden: the live region already announces it,
    // and the button keeps its own name ("Copy subject").
    const showStatus = (button, ok) => {
        let label = button.querySelector('.copy-feedback');
        if (!label) {
            label = document.createElement('span');
            label.className = 'copy-feedback ms-1';
            label.setAttribute('aria-hidden', 'true');
            button.append(label);
        }
        label.textContent = ok ? 'Copied' : 'Copy failed';

        const variant = ok ? 'btn-success' : 'btn-danger';
        button.classList.remove('btn-success', 'btn-danger');
        button.classList.replace('btn-outline-secondary', variant) || button.classList.add(variant);

        clearTimeout(button.copyTimer);
        button.copyTimer = setTimeout(() => {
            label.remove();
            button.classList.remove('btn-success', 'btn-danger');
            button.classList.add('btn-outline-secondary');
        }, FEEDBACK_MS);
    };

    const succeeded = (button) => {
        showStatus(button, true);
        announce(copiedMessage(button));
    };

    const failed = (button, err) => {
        console.error('Copy failed: ', err);
        showStatus(button, false);
        announce(FAILED);
    };

    const initRichCopy = () => {
        document.querySelectorAll('.copy-button').forEach((button) => {
            button.addEventListener('click', async () => {
                const copyMe = button.closest('.email-section')?.querySelector('.email-text');
                if (!copyMe) {
                    failed(button, new Error('Copy target (.email-text) not found.'));
                    return;
                }

                try {
                    const htmlBlob = new Blob([copyMe.innerHTML], { type: 'text/html' });
                    await navigator.clipboard.write([new ClipboardItem({ 'text/html': htmlBlob })]);
                    succeeded(button);
                } catch (err) {
                    // Fall back to plain text if a rich (HTML) clipboard write isn't supported.
                    try {
                        await navigator.clipboard.writeText(copyMe.innerText);
                        succeeded(button);
                    } catch (fallbackErr) {
                        failed(button, fallbackErr);
                    }
                }
            });
        });
    };

    const initTextCopy = () => {
        // Buttons with data-copy-status (2FA setup key) have their own handler in two-factor.js.
        document.querySelectorAll('[data-copy-text]:not([data-copy-status])').forEach((button) => {
            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(button.dataset.copyText);
                    succeeded(button);
                } catch (err) {
                    failed(button, err);
                }
            });
        });
    };

    const init = () => {
        if (!document.querySelector('.copy-button, [data-copy-text]:not([data-copy-status])')) return;
        liveRegion();
        initRichCopy();
        initTextCopy();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
