// Two-factor setup helpers (T-018): copy the setup key, and copy / download / print
// recovery codes. Everything is wired with data attributes (no inline handlers, so a
// strict CSP works). Controls are hidden until this runs, so without JS nobody sees
// buttons that can't work.
(() => {
    'use strict';

    const FAILED = "Couldn't copy. Select the text and press Ctrl+C (⌘C on Mac).";

    const announce = (button, message) => {
        const region = document.getElementById(button.dataset.copyStatus || '');
        if (region) region.textContent = message;
    };

    // A short visible "Copied" next to the button; the status text itself stays.
    const flashVisible = (button) => {
        const visible = button.parentElement?.querySelector('[data-copy-visible]');
        if (!visible) return;
        visible.textContent = 'Copied';
        setTimeout(() => { visible.textContent = ''; }, 3000);
    };

    const copy = async (button, text) => {
        try {
            await navigator.clipboard.writeText(text);
            announce(button, button.dataset.copyDone || 'Copied.');
            flashVisible(button);
        } catch (e) {
            announce(button, FAILED);
        }
    };

    const listText = (id) => {
        const list = document.getElementById(id);
        if (!list) return { list: null, text: '' };
        const codes = [...list.querySelectorAll('li')].map((li) => li.textContent.trim());
        return { list, text: codes.join('\n') };
    };

    const init = () => {
        document.querySelectorAll('[data-js-only]').forEach((el) => { el.hidden = false; });

        document.addEventListener('click', (event) => {
            const button = event.target.closest('button');
            if (!button) return;

            // Only the 2FA setup-key copy button (it has data-copy-status); other
            // [data-copy-text] buttons (dashboard To/Subject) belong to copy-buttons.js.
            if (button.dataset.copyText !== undefined && button.dataset.copyStatus) {
                copy(button, button.dataset.copyText);
            } else if (button.dataset.copyList) {
                copy(button, listText(button.dataset.copyList).text);
            } else if (button.dataset.recoveryDownload) {
                const { list, text } = listText(button.dataset.recoveryDownload);
                if (!list) return;
                const blob = new Blob([`${list.dataset.fileHeader}\n\n${text}\n`], { type: 'text/plain' });
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = list.dataset.fileName || 'recovery-codes.txt';
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(link.href);
                announce(button, 'Recovery codes downloaded.');
            } else if (button.dataset.recoveryPrint) {
                // Print only the codes: a bare window with just the header and the list.
                const { list, text } = listText(button.dataset.recoveryPrint);
                const win = list && window.open('', '_blank', 'noopener=no');
                if (!win) {
                    announce(button, "Couldn't open the print view. Use your browser's Print instead.");
                    return;
                }
                const doc = win.document;
                doc.title = list.dataset.fileName || 'Recovery codes';
                const heading = doc.createElement('h1');
                heading.textContent = list.dataset.fileHeader || '';
                heading.style.font = '16px sans-serif';
                const pre = doc.createElement('pre');
                pre.textContent = text;
                pre.style.font = '20px monospace';
                doc.body.append(heading, pre);
                announce(button, 'Print view opened.');
                win.focus();
                win.print();
                win.close();
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
