// Light / Dark / Auto theme switcher built on Bootstrap's colour modes.
(() => {
    'use strict';

    const stored = () => localStorage.getItem('theme');
    const store = (t) => localStorage.setItem('theme', t);
    const systemDark = () => window.matchMedia('(prefers-color-scheme: dark)').matches;
    const preferred = () => stored() || 'auto';

    const apply = (theme) => {
        const resolved = theme === 'auto' ? (systemDark() ? 'dark' : 'light') : theme;
        document.documentElement.setAttribute('data-bs-theme', resolved);
    };

    const markActive = (theme) => {
        document.querySelectorAll('[data-bs-theme-value]').forEach((el) => {
            const active = el.getAttribute('data-bs-theme-value') === theme;
            el.classList.toggle('active', active);
            el.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    };

    // Keep "auto" in sync with the OS setting as it changes.
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        if (preferred() === 'auto') apply('auto');
    });

    // Apply immediately (the inline <head> script already prevented a flash).
    apply(preferred());

    const init = () => {
        markActive(preferred());
        document.querySelectorAll('[data-bs-theme-value]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const theme = btn.getAttribute('data-bs-theme-value');
                store(theme);
                apply(theme);
                markActive(theme);
            });
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
