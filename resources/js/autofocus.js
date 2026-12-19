// Show the focus ring on an element the page focuses for the user (T-044 review).
// Browsers focus [autofocus] on load without :focus-visible for buttons and links, so a
// keyboard user returning to e.g. /?open=unknown couldn't see where focus was until the
// next key press. Re-focus it with focusVisible (Firefox, Safari 18.4+); Chromium ignores
// that option, so data-focus-visible also draws the ring via CSS (resources/css/app.css)
// until the element loses focus. Text fields always show the ring already.
const TEXT_ENTRY = 'input:not([type="button"]):not([type="submit"]):not([type="checkbox"]):not([type="radio"]), textarea, select, [contenteditable]';

export const focusVisibly = (el) => {
    if (!el) return;
    el.setAttribute('data-focus-visible', '');
    el.addEventListener('blur', () => el.removeAttribute('data-focus-visible'), { once: true });
    if (document.activeElement !== el) el.focus({ focusVisible: true });
};

const init = () => {
    // The browser's autofocus may not have run yet when modules execute, so find the
    // page's first visible [autofocus] (dialogs handle their own) instead of trusting
    // document.activeElement.
    const el = [...document.querySelectorAll('[autofocus]')]
        .find((candidate) => !candidate.closest('dialog') && candidate.checkVisibility?.() !== false && candidate.getClientRects().length > 0);
    const active = document.activeElement;
    if (el && !el.matches(TEXT_ENTRY) && (!active || active === document.body || active === el)) {
        focusVisibly(el);
    }
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
