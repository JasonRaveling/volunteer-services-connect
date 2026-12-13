// Clipboard helpers for the generated-email views. All copy buttons are icon-only,
// so feedback is a brief colour flash rather than replacing their content.
//  - .copy-button     -> copies its section's .email-text block as rich text (HTML),
//    so colours/formatting paste into an email client (falls back to plain text).
//  - [data-copy-text] -> copies its data-copy-text value as plain text (To / Subject).
(() => {
    'use strict';

    const flashOk = (button) => {
        button.classList.replace('btn-outline-secondary', 'btn-success');
        setTimeout(() => button.classList.replace('btn-success', 'btn-outline-secondary'), 1200);
    };

    const initRichCopy = () => {
        document.querySelectorAll('.copy-button').forEach((button) => {
            button.addEventListener('click', async () => {
                const copyMe = button.closest('.email-section')?.querySelector('.email-text');
                if (!copyMe) {
                    console.error('Copy target (.email-text) not found.');
                    return;
                }

                try {
                    const htmlBlob = new Blob([copyMe.innerHTML], { type: 'text/html' });
                    await navigator.clipboard.write([new ClipboardItem({ 'text/html': htmlBlob })]);
                    flashOk(button);
                } catch (err) {
                    // Fall back to plain text if a rich (HTML) clipboard write isn't supported.
                    try {
                        await navigator.clipboard.writeText(copyMe.innerText);
                        flashOk(button);
                    } catch (fallbackErr) {
                        console.error('Failed to copy content: ', fallbackErr);
                    }
                }
            });
        });
    };

    const initTextCopy = () => {
        document.querySelectorAll('[data-copy-text]').forEach((button) => {
            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(button.dataset.copyText);
                    flashOk(button);
                } catch (err) {
                    console.error('Failed to copy text: ', err);
                }
            });
        });
    };

    const init = () => {
        initRichCopy();
        initTextCopy();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
