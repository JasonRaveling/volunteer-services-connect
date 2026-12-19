// One shared polite live region for short "it worked" messages that have no visible
// place of their own (e.g. "Hall A added and selected" after the quick-add dialog closes).
// Call ensureAnnouncer() at start-up so the region exists before the first message
// (screen readers ignore live regions that appear together with their text).
// Framework-free: visually hidden with CSSOM (allowed by our CSP), no class names.
let region;

export const ensureAnnouncer = () => {
    if (!region) {
        region = document.createElement('div');
        region.setAttribute('role', 'status');
        region.setAttribute('aria-live', 'polite');
        region.dataset.announcer = '';
        Object.assign(region.style, {
            position: 'absolute', width: '1px', height: '1px', padding: '0', margin: '-1px',
            overflow: 'hidden', clip: 'rect(0, 0, 0, 0)', whiteSpace: 'nowrap', border: '0',
        });
        document.body.append(region);
    }
    return region;
};

export const announce = (message) => {
    const el = ensureAnnouncer();
    // Clear first so the same message twice in a row is read again; the delay also lets
    // focus settle (e.g. back on a dialog's opener) before the message is spoken.
    el.textContent = '';
    setTimeout(() => { el.textContent = message; }, 150);
};
