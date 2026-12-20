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

const Delta = Quill.import('delta');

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

    // A token takes the inline formats at the cursor (bold, italic, ...), as typed text
    // would, but never a link. Without the link: false, a token typed right after a link
    // lands inside the link, and {{ volunteer_list }} then turns the whole generated list
    // into links (T-024). The formats are read from Quill rather than inherited from the
    // neighbouring text, so a format toggled on or off at the cursor is honoured (T-071).
    // Highlighted text is replaced, taking the format of its first character (T-080);
    // delete + insert go in one change, so one undo brings the text back.
    const INLINE = ['bold', 'italic', 'underline', 'strike'];

    const insertIntoQuill = (quill, text) => {
        const range = quill.getSelection(true) ?? { index: quill.getLength(), length: 0 };
        const current = quill.getFormat(range.index, range.length ? 1 : 0);
        const formats = { link: false };
        INLINE.forEach((name) => { formats[name] = Boolean(current[name]); });
        const change = new Delta().retain(range.index);
        if (range.length) change.delete(range.length);
        quill.updateContents(change.insert(text, formats), 'user');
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

    // Toolbar toggle state (T-036, T-071). Quill 2 sets aria-pressed with ql-active itself
    // (CSS styles [aria-pressed="true"] as the non-colour "on" cue), but:
    // - it also puts aria-pressed on the action buttons (indent, clear formatting), which
    //   aren't toggles; a MutationObserver keeps it off them, whatever re-adds it;
    // - it resets every button to "off" whenever the editor loses focus, so tabbing to the
    //   toolbar would always hear "not pressed". Show the formats at the last caret
    //   position instead: that's where a toolbar click applies them;
    // - a shortcut (Ctrl+B) at a bare caret changes the format without an editor-change
    //   event, so the toolbar isn't refreshed until the next keystroke.
    const trackToolbarState = (quill) => {
        const toolbar = quill.getModule('toolbar');
        const container = toolbar?.container;
        if (!container) return;
        // Quill names these "indent: -1" / "indent: +1"; give them plain names.
        container.querySelector('button.ql-indent[value="-1"]')?.setAttribute('aria-label', 'Decrease indent');
        container.querySelector('button.ql-indent[value="+1"]')?.setAttribute('aria-label', 'Increase indent');

        const actions = [...container.querySelectorAll('button.ql-clean, button.ql-indent')];
        const stripPressed = () => actions.forEach((b) => b.removeAttribute('aria-pressed'));
        stripPressed();
        new MutationObserver(stripPressed).observe(container, { subtree: true, attributeFilter: ['aria-pressed'] });

        let lastRange = null;
        const clamp = (range) => {
            const max = Math.max(quill.getLength() - 1, 0);
            const index = Math.min(range.index, max);
            return { index, length: Math.min(range.length, max - index) };
        };
        // Registered after the toolbar's own listener, so this runs after Quill's update.
        quill.on('editor-change', (type, range) => {
            if (type === 'selection-change' && range) lastRange = range;
            if (!quill.hasFocus() && lastRange) toolbar.update(clamp(lastRange));
        });
        quill.root.addEventListener('keydown', (event) => {
            if (!(event.ctrlKey || event.metaKey)) return;
            setTimeout(() => { if (quill.hasFocus()) toolbar.update(quill.getSelection()); }, 0);
        });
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
            trackToolbarState(quill);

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
