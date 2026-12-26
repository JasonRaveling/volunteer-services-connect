// Manual copy (Ctrl+C, context menu) from an email preview (.email-text), T-120. In dark
// mode app.css shows the generated email in light tints, and the browser would copy those
// computed colours (plus its own fonts and backgrounds). Instead, copy the original markup
// with its inline, email-safe styles, the same as the Copy button. Applies only when the
// whole selection lies inside one .email-text; anything else keeps the browser's default.
// Runs in both themes, so a copy is the same whatever the theme. No feedback: it's a native copy.
const LINE = /^(LI|P|H[1-6])$/;
const previewOf = (node) => (node instanceof Element ? node : node?.parentElement)?.closest('.email-text') ?? null;

document.addEventListener('copy', (event) => {
    const selection = document.getSelection();
    if (!selection || selection.rangeCount !== 1 || selection.isCollapsed || !event.clipboardData) return;

    const range = selection.getRangeAt(0);
    const preview = previewOf(range.commonAncestorContainer);
    if (!preview || previewOf(range.startContainer) !== preview || previewOf(range.endContainer) !== preview) return;

    // The selected nodes, wrapped in shallow copies of their ancestors up to (not including)
    // the preview, so they keep their inline styles. A selection within one line (li, p,
    // heading) is inline text: that line becomes a <span> with the line's style, so a few
    // words paste mid-sentence, not as a new bullet (T-120 review). Inline ancestors inside
    // the line (small, strong…) are still copied. Across lines, the lists are kept.
    let content = range.cloneContents();
    for (let node = range.commonAncestorContainer; node && node !== preview; node = node.parentNode) {
        if (!(node instanceof Element)) continue;
        const line = LINE.test(node.tagName);
        const shell = line ? document.createElement('span') : node.cloneNode(false);
        if (line && node.hasAttribute('style')) shell.setAttribute('style', node.getAttribute('style'));
        shell.append(content);
        content = shell;
        if (line) break;
    }
    const wrapper = document.createElement('div');
    wrapper.append(content);

    event.clipboardData.setData('text/html', wrapper.innerHTML);
    event.clipboardData.setData('text/plain', selection.toString());
    event.preventDefault();
});
