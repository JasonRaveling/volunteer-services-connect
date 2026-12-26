// Idle sign-out on signed-in pages (T-112). The desk PCs are shared: the server ends a
// session after SESSION_LIFETIME idle minutes, but a page left open would still show its
// data. So, from the warning dialog in partials/idle-timeout:
//   - shortly before the end (data-warn seconds), the warning opens; "Stay signed in"
//     (or any other way of closing it) pings the server, which starts the time again;
//   - at the end (data-lifetime seconds), sign out and go to the login page with a notice.
// The last activity is shared by every tab through localStorage, so working in one tab
// keeps the others open. While someone is active but the page makes no requests (e.g.
// typing a long text), the server is pinged now and then so the session doesn't end
// under them. Unsaved work isn't saved for them: the warning gives time to do it.
import { closeDialog, openDialog } from './dialog';

const STORAGE_KEY = 'vsc.lastActivity';
const SIGNED_OUT_KEY = 'vsc.signedOut';
const ACTIVITY_EVENTS = ['pointerdown', 'keydown', 'wheel', 'touchstart', 'input'];

const dialog = document.querySelector('dialog[data-idle-timeout]');

if (dialog) {
    const lifetime = Number(dialog.dataset.lifetime) * 1000;
    const warnBefore = Number(dialog.dataset.warn) * 1000;
    // Ping at most this often while active (a page load or any request also counts).
    const pingEvery = Math.min(5 * 60 * 1000, lifetime / 4);
    const token = document.querySelector('meta[name="csrf-token"]')?.content;

    let lastLocal = Date.now();
    let lastPing = lastLocal;
    let signingOut = false;

    const stored = () => {
        try {
            return Number(localStorage.getItem(STORAGE_KEY)) || 0;
        } catch {
            return 0; // storage blocked: this tab only
        }
    };
    const store = (time) => {
        try {
            localStorage.setItem(STORAGE_KEY, String(time));
        } catch {
            // storage blocked: this tab only
        }
    };
    const lastActivity = () => Math.max(lastLocal, stored());

    const post = (url) => fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
    });

    // Signing out in one tab signs out them all (T-112 review): the tab that signs out
    // writes this key once the server has ended the session, and the other tabs, told by
    // the `storage` event, go to the login page too. The reason picks the login notice.
    const loginUrl = (reason) => (reason === 'idle' ? dialog.dataset.loginUrl : dialog.dataset.signedOutUrl);
    const announceSignOut = (reason) => {
        try {
            localStorage.setItem(SIGNED_OUT_KEY, JSON.stringify({ at: Date.now(), reason }));
        } catch {
            // storage blocked: the other tabs sign out on their own timers
        }
    };

    const signOut = (reason = 'idle') => {
        if (signingOut) return;
        signingOut = true;
        clearInterval(timer);
        const go = () => {
            announceSignOut(reason);
            window.location.assign(loginUrl(reason));
        };
        // A 401/419 means the session had already ended: just go.
        post(dialog.dataset.logoutUrl).then(go, go);
    };

    // Log out from the user menu: sign out first, then tell the other tabs (no-JS: the plain form post).
    document.addEventListener('submit', (event) => {
        if (!(event.target instanceof HTMLFormElement) || !event.target.matches('form[action$="/logout"]')) return;
        event.preventDefault();
        signOut('manual');
    });

    window.addEventListener('storage', (event) => {
        if (event.key !== SIGNED_OUT_KEY || !event.newValue || signingOut) return;
        let reason = 'manual';
        try {
            reason = JSON.parse(event.newValue).reason;
        } catch {
            // keep 'manual'
        }
        signingOut = true;
        clearInterval(timer);
        window.location.assign(loginUrl(reason));
    });

    const ping = () => {
        lastPing = Date.now();
        post(dialog.dataset.keepAliveUrl).then((response) => {
            if (response.status === 401 || response.status === 419) signOut();
        }, () => {
            // Offline for a moment: the next activity tries again.
            lastPing = 0;
        });
    };

    const markActive = (force = false) => {
        const now = Date.now();
        if (!force && now - lastLocal < 1000) return;
        lastLocal = now;
        store(now);
        if (force || now - lastPing >= pingEvery) ping();
    };

    // Activity behind the open warning doesn't count: staying needs a deliberate choice.
    const onActivity = () => {
        if (!dialog.open) markActive();
    };
    ACTIVITY_EVENTS.forEach((type) => document.addEventListener(type, onActivity, { capture: true, passive: true }));

    let closingQuietly = false;
    dialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-idle-stay]')) closeDialog(dialog);
        // Sign out now: like the user menu's Log out (POST, then every tab to plain /login).
        else if (event.target.closest('[data-idle-signout]')) signOut('manual');
    });
    // Stay signed in, Esc or the Close icon: all mean "I'm here".
    dialog.addEventListener('close', () => {
        if (closingQuietly) {
            closingQuietly = false;
        } else if (!signingOut) {
            markActive(true);
        }
    });

    // Focus goes to Stay signed in, and back to where it was when the warning closes. The
    // text names the clock time of the sign-out (not a countdown), so it stays right even
    // when the warning is found late in a background tab, and screen readers aren't spammed.
    const deadline = dialog.querySelector('[data-idle-deadline]');
    const openWarning = () => {
        if (deadline) {
            const at = new Date(lastActivity() + lifetime);
            deadline.textContent = `at ${at.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}`;
        }
        openDialog(dialog);
    };

    const tick = () => {
        const idle = Date.now() - lastActivity();
        if (idle >= lifetime) {
            signOut();
        } else if (idle >= lifetime - warnBefore) {
            if (!dialog.open) openWarning();
        } else if (dialog.open) {
            // Someone was active in another tab.
            closingQuietly = true;
            closeDialog(dialog);
        }
    };

    store(lastLocal); // this page load was activity
    const timer = setInterval(tick, 1000);
}
