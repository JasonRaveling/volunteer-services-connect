// Clipboard helpers for the generated-email views.
//  - .copy-button     -> copies its section's .email-text block as rich text (HTML),
//    so colours/formatting paste into an email client, plus a text/plain copy for
//    plain-text-only targets (falls back to writeText where ClipboardItem fails).
//  - [data-copy-text] -> copies its data-copy-text value as plain text (To / Subject).
// Feedback (A-21): the button shows "Copied" (or "Copy failed") as visible text, not
// colour alone, and one shared polite live region announces e.g. "Subject copied".
// Framework-free: the button gets data-state="copied|failed" for 2s, so CSS can style
// it (e.g. data-[state=copied]:bg-green-700); no framework class names here.
(() => {
    'use strict';

    const FEEDBACK_MS = 2000;
    const FAILED = "Couldn't copy. Select the text and press Ctrl+C (⌘C on Mac).";
    let region;

    // Screen-reader-only, without relying on a framework's sr-only/visually-hidden class.
    // CSSOM writes are allowed by our CSP.
    const visuallyHide = (el) => Object.assign(el.style, {
        position: 'absolute', width: '1px', height: '1px', padding: '0', margin: '-1px',
        overflow: 'hidden', clip: 'rect(0, 0, 0, 0)', whiteSpace: 'nowrap', border: '0',
    });

    // Created once at start-up (before any message), so screen readers pick up changes.
    const liveRegion = () => {
        if (!region) {
            region = document.createElement('div');
            visuallyHide(region);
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
        let label = button.querySelector('[data-copy-feedback]');
        if (!label) {
            label = document.createElement('span');
            label.dataset.copyFeedback = '';
            label.setAttribute('aria-hidden', 'true');
            button.append(label);
        }
        // Leading space: separates the text from the icon in an inline button, and is
        // dropped automatically in a flex button that uses gap instead.
        label.textContent = ok ? ' Copied' : ' Copy failed';
        button.dataset.state = ok ? 'copied' : 'failed';

        clearTimeout(button.copyTimer);
        button.copyTimer = setTimeout(() => {
            label.remove();
            delete button.dataset.state;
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
                    // Both flavours: rich for email clients, plain text for plain-only
                    // targets (a text field, a terminal), which would otherwise paste nothing.
                    const htmlBlob = new Blob([copyMe.innerHTML], { type: 'text/html' });
                    const textBlob = new Blob([copyMe.innerText], { type: 'text/plain' });
                    await navigator.clipboard.write([new ClipboardItem({ 'text/html': htmlBlob, 'text/plain': textBlob })]);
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
