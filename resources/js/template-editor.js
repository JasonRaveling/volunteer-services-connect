// Per-user email template editor: a Quill (self-hosted WYSIWYG) body editor plus
// "insert variable" buttons that drop {{ tokens }} into the focused field.
import Quill from 'quill';
import 'quill/dist/quill.snow.css';

// Keep the editor to what the server's sanitiser (App\Support\TemplateSanitizer) keeps,
// so what staff see while editing is what gets saved. Pasted h4-h6 become paragraphs,
// and sub/sup/code lose their formatting but keep their text.
const Header = Quill.import('formats/header');
class TemplateHeader extends Header {}
TemplateHeader.tagName = ['H1', 'H2', 'H3'];
Quill.register(TemplateHeader, true);

const Link = Quill.import('formats/link');
Link.PROTOCOL_WHITELIST = ['http', 'https', 'mailto', 'tel'];

const FORMATS = ['bold', 'italic', 'underline', 'strike', 'link', 'list', 'indent', 'align', 'header', 'blockquote'];

(() => {
    'use strict';

    const insertIntoInput = (input, text) => {
        const start = input.selectionStart ?? input.value.length;
        const end = input.selectionEnd ?? input.value.length;
        input.value = input.value.slice(0, start) + text + input.value.slice(end);
        input.selectionStart = input.selectionEnd = start + text.length;
        input.focus();
    };

    // Inline formats a token must not pick up from the text before it. Without this, a
    // token typed right after a link lands inside the link, and {{ volunteer_list }} then
    // turns the whole generated list into links (T-024).
    const PLAIN = { link: false, bold: false, italic: false, underline: false, strike: false };

    const insertIntoQuill = (quill, text) => {
        const range = quill.getSelection(true) ?? { index: quill.getLength() };
        quill.insertText(range.index, text, PLAIN, 'user');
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
                formats: FORMATS,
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
