// Per-user email template editor: a Quill (self-hosted WYSIWYG) body editor plus
// "insert variable" buttons that drop {{ tokens }} into the focused field.
import Quill from 'quill';
import 'quill/dist/quill.snow.css';

(() => {
    'use strict';

    const insertIntoInput = (input, text) => {
        const start = input.selectionStart ?? input.value.length;
        const end = input.selectionEnd ?? input.value.length;
        input.value = input.value.slice(0, start) + text + input.value.slice(end);
        input.selectionStart = input.selectionEnd = start + text.length;
        input.focus();
    };

    const insertIntoQuill = (quill, text) => {
        const range = quill.getSelection(true) ?? { index: quill.getLength() };
        quill.insertText(range.index, text, 'user');
        quill.setSelection(range.index + text.length);
    };

    const init = () => {
        const sections = document.querySelectorAll('[data-template]');
        if (!sections.length) return;

        const form = sections[0].closest('form');

        sections.forEach((section) => {
            const subject = section.querySelector('[data-editor-subject]');
            const bodyEl = section.querySelector('[data-editor-body]');
            const bodyInput = section.querySelector('[data-editor-body-input]');

            const quill = new Quill(bodyEl, {
                theme: 'snow',
                modules: {
                    toolbar: [
                        ['bold', 'italic', 'underline'],
                        [{ list: 'ordered' }, { list: 'bullet' }],
                        ['link'],
                        ['clean'],
                    ],
                },
            });
            quill.root.style.minHeight = '12rem';

            // Track the last-focused field so insert buttons target it.
            let activeTarget = 'body';
            subject.addEventListener('focus', () => { activeTarget = 'subject'; });
            quill.on('selection-change', (range) => { if (range) activeTarget = 'body'; });

            section.querySelectorAll('[data-insert-token]').forEach((button) => {
                button.addEventListener('click', () => {
                    const token = `{{ ${button.dataset.insertToken} }}`;
                    if (activeTarget === 'subject') {
                        insertIntoInput(subject, token);
                    } else {
                        insertIntoQuill(quill, token);
                    }
                });
            });

            // Keep the hidden input in sync (initial + on submit).
            bodyInput.value = quill.root.innerHTML;
            form?.addEventListener('submit', () => {
                bodyInput.value = quill.root.innerHTML;
            });
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
