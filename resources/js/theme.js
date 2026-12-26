// Light / Dark / Auto theme switcher. Sets data-theme on <html> (Tailwind's dark:
// variant, see resources/css/app.css).
(() => {
    'use strict';

    // Storage can be blocked (private modes, site settings): the switcher then still works for
    // the visit, and an error here mustn't stop the modules imported after it (T-107).
    const stored = () => {
        try {
            return localStorage.getItem('theme');
        } catch {
            return null;
        }
    };
    const store = (t) => {
        try {
            localStorage.setItem('theme', t);
        } catch {
            // not remembered
        }
    };
    const systemDark = () => window.matchMedia('(prefers-color-scheme: dark)').matches;
    const preferred = () => stored() || 'auto';

    const apply = (theme) => {
        const resolved = theme === 'auto' ? (systemDark() ? 'dark' : 'light') : theme;
        document.documentElement.setAttribute('data-theme', resolved);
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

    // Theme buttons (the navbar's Theme menu): <button data-theme-value="light|dark|auto">.
    const BUTTONS = '[data-theme-value]';
    const valueOf = (el) => el.getAttribute('data-theme-value');

    const markActive = (theme) => {
        document.querySelectorAll(BUTTONS).forEach((el) => {
            const active = valueOf(el) === theme;
            el.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        // The icon-only menu button's name is the choice: "Theme: Auto" (T-033 Part 3 #13,
        // T-051); its icon follows <html data-theme-choice> (app.blade.php).
        const choice = NAMES[theme] ? theme : 'auto';
        document.documentElement.setAttribute('data-theme-choice', choice);
        document.querySelectorAll('[data-theme-current]').forEach((el) => {
            el.textContent = `Theme: ${NAMES[choice]}`;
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
