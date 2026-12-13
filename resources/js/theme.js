// Light / Dark / Auto theme switcher. Sets data-theme (Tailwind's dark: variant, see
// resources/css/app.css) and, until migration phase 5, data-bs-theme (Bootstrap).
(() => {
    'use strict';

    const stored = () => localStorage.getItem('theme');
    const store = (t) => localStorage.setItem('theme', t);
    const systemDark = () => window.matchMedia('(prefers-color-scheme: dark)').matches;
    const preferred = () => stored() || 'auto';

    const apply = (theme) => {
        const resolved = theme === 'auto' ? (systemDark() ? 'dark' : 'light') : theme;
        document.documentElement.setAttribute('data-theme', resolved);
        document.documentElement.setAttribute('data-bs-theme', resolved);
    };

    // A user's switch is instant: transitions are off for one frame (see app.css).
    const applyWithoutTransitions = (theme) => {
        const root = document.documentElement;
        root.setAttribute('data-theme-switching', '');
        apply(theme);
        void getComputedStyle(root).color; // flush styles before transitions come back
        requestAnimationFrame(() => root.removeAttribute('data-theme-switching'));
    };

    const NAMES = { light: 'Light', dark: 'Dark', auto: 'Auto' };

    // Theme buttons: data-theme-value (converted markup) or data-bs-theme-value (Bootstrap navbar).
    const BUTTONS = '[data-theme-value], [data-bs-theme-value]';
    const valueOf = (el) => el.getAttribute('data-theme-value') ?? el.getAttribute('data-bs-theme-value');

    const markActive = (theme) => {
        document.querySelectorAll(BUTTONS).forEach((el) => {
            const active = valueOf(el) === theme;
            el.classList.toggle('active', active); // Bootstrap markup only; remove in phase 5
            el.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        // The menu button's name includes the choice: "Theme: Auto" (T-033 Part 3 #13).
        document.querySelectorAll('[data-theme-current]').forEach((el) => {
            el.textContent = `: ${NAMES[theme] ?? NAMES.auto}`;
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
        document.querySelectorAll(BUTTONS).forEach((btn) => {
            btn.addEventListener('click', () => {
                const theme = valueOf(btn);
                store(theme);
                applyWithoutTransitions(theme);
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
