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

    // A-15: Tab and Shift+Tab move focus out of the editor like any other field
    // (WCAG 2.1.2) instead of inserting a tab or indenting. Quill skips bindings set to
    // null, so with every default Tab binding removed the browser's focus move happens.
    const TAB_LEAVES_EDITOR = {
        tab: null,
        indent: null,
        outdent: null,
        'indent code-block': null,
        'outdent code-block': null,
        'remove tab': null,
        'table tab': null,
    };

    // Give the editable area the visible "Body" label as its name, plus the hint.
    const labelEditor = (quill, section) => {
        const label = section.querySelector('[data-editor-body-label]');
        const hint = section.querySelector('[data-editor-body-hint]');
        const error = section.querySelector('[data-editor-body-error]');
        quill.root.setAttribute('role', 'textbox');
        quill.root.setAttribute('aria-multiline', 'true');
        // An id, so the error summary's link ("#boe-body") lands in the editor.
        if (section.dataset.template) quill.root.id = `${section.dataset.template}-body`;
        if (label?.id) quill.root.setAttribute('aria-labelledby', label.id);
        const describedBy = [error?.id, hint?.id].filter(Boolean).join(' ');
        if (describedBy) quill.root.setAttribute('aria-describedby', describedBy);
        if (error) quill.root.setAttribute('aria-invalid', 'true');
        label?.addEventListener('click', () => quill.focus());
    };

    // Toolbar toggle state for assistive tech and as a non-colour cue (CSS adds an
    // underline to [aria-pressed="true"]): mirror Quill's ql-active class.
    const trackPressedButtons = (quill) => {
        const toolbar = quill.getModule('toolbar')?.container;
        if (!toolbar) return;
        // Quill names these "indent: -1" / "indent: +1"; give them plain names.
        toolbar.querySelector('button.ql-indent[value="-1"]')?.setAttribute('aria-label', 'Decrease indent');
        toolbar.querySelector('button.ql-indent[value="+1"]')?.setAttribute('aria-label', 'Increase indent');
        const toggles = [...toolbar.querySelectorAll('button')].filter((b) => !b.classList.contains('ql-clean') && !b.classList.contains('ql-indent'));
        const sync = () => toggles.forEach((b) => b.setAttribute('aria-pressed', b.classList.contains('ql-active') ? 'true' : 'false'));
        sync();
        quill.on('editor-change', () => setTimeout(sync, 0)); // after Quill updates the classes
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
                        // Nesting moved from Tab to these buttons (Tab now leaves the editor).
                        [{ indent: '-1' }, { indent: '+1' }],
                        ['link'],
                        ['clean'],
                    ],
                    keyboard: { bindings: TAB_LEAVES_EDITOR },
                },
            });
            quill.root.style.minHeight = '12rem';
            labelEditor(quill, section);
            trackPressedButtons(quill);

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
