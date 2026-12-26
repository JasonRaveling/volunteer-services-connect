import { focusVisibly } from './autofocus';
// Security keys and passkeys (T-019): runs the WebAuthn ceremony for a
// [data-webauthn="register|assert"] button, puts the result (JSON) in the form's
// hidden "credential" field and submits the form, so the server does all checks
// and the normal page flow (redirects, flash messages) still applies.
// Feedback goes to the visible role="status" region named by data-status; focus
// stays on the button. The only automatic prompt is the sign-in challenge's
// data-webauthn-autostart (T-116): once per page load, never again after a cancel or error.
(() => {
    'use strict';

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;

    // --- base64url <-> ArrayBuffer ---
    const toBuffer = (base64url) => {
        const base64 = base64url.replace(/-/g, '+').replace(/_/g, '/');
        const padded = base64 + '='.repeat((4 - (base64.length % 4)) % 4);
        const binary = atob(padded);
        return Uint8Array.from(binary, (c) => c.charCodeAt(0)).buffer;
    };
    const toBase64url = (buffer) => {
        const bytes = new Uint8Array(buffer);
        let binary = '';
        bytes.forEach((b) => { binary += String.fromCharCode(b); });
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    };

    const decodeCreation = (options) => ({
        ...options,
        challenge: toBuffer(options.challenge),
        user: { ...options.user, id: toBuffer(options.user.id) },
        excludeCredentials: (options.excludeCredentials || []).map((c) => ({ ...c, id: toBuffer(c.id) })),
    });
    const decodeRequest = (options) => ({
        ...options,
        challenge: toBuffer(options.challenge),
        allowCredentials: (options.allowCredentials || []).map((c) => ({ ...c, id: toBuffer(c.id) })),
    });

    const encodeCredential = (credential) => {
        const r = credential.response;
        const response = { clientDataJSON: toBase64url(r.clientDataJSON) };
        if (r.attestationObject) {
            response.attestationObject = toBase64url(r.attestationObject);
            if (typeof r.getTransports === 'function') response.transports = r.getTransports();
        }
        if (r.authenticatorData) response.authenticatorData = toBase64url(r.authenticatorData);
        if (r.signature) response.signature = toBase64url(r.signature);
        if (r.userHandle) response.userHandle = toBase64url(r.userHandle);
        return {
            id: credential.id,
            rawId: toBase64url(credential.rawId),
            type: credential.type,
            response,
            clientExtensionResults: credential.getClientExtensionResults?.() || {},
            authenticatorAttachment: credential.authenticatorAttachment || null,
        };
    };

    const setStatus = (button, text) => {
        const region = document.getElementById(button.dataset.status || '');
        if (region) region.textContent = text;
    };

    // Still on the page, enabled and visible: somewhere focus can go back to.
    const canFocus = (el) => el instanceof HTMLElement && el !== document.body && el.isConnected
        && !el.disabled && !el.closest('[hidden], [inert]') && el.getClientRects().length > 0;

    const setBusy = (button, busy) => {
        button.disabled = busy;
        // The `hidden` attribute, not a framework class, so any CSS works.
        const spinner = button.querySelector('[data-webauthn-spinner]');
        if (spinner) spinner.hidden = !busy;
    };

    // T-116: a browser that refuses a prompt without a click (e.g. Safari) rejects at once
    // with NotAllowedError; a person cancelling takes longer than this.
    const REFUSED_WITHIN_MS = 1000;

    const run = async (button, { auto = false } = {}) => {
        const form = button.closest('form');
        const field = form?.querySelector('[data-webauthn-credential]');
        if (!form || !field) return;

        // Where the user was (the name field after Enter, the button after a click), so a
        // cancel or error returns focus there (T-061 review). Disabling the button below
        // would otherwise drop focus to <body>.
        const returnTo = document.activeElement;

        setBusy(button, true);
        setStatus(button, button.dataset.msgWaiting);
        let askedAt = null;

        try {
            const res = await fetch(button.dataset.optionsUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('options');
            const options = await res.json();

            askedAt = performance.now();
            const credential = button.dataset.webauthn === 'register'
                ? await navigator.credentials.create({ publicKey: decodeCreation(options) })
                : await navigator.credentials.get({ publicKey: decodeRequest(options) });

            field.value = JSON.stringify(encodeCredential(credential));
            form.submit(); // the server checks it and redirects
        } catch (error) {
            // The auto-started prompt was refused by the browser, not by the person: fall
            // back to the button quietly (nothing announced as a failure).
            if (auto && error?.name === 'NotAllowedError' && askedAt !== null && performance.now() - askedAt < REFUSED_WITHIN_MS) {
                setStatus(button, '');
                setBusy(button, false);
                button.focus();
                return;
            }

            // SecurityError: the browser won't use the site's relying party ID at this address
            // (an IP address, or a host that doesn't match APP_URL / WEBAUTHN_ID). Retrying can't
            // help, so say why (T-077).
            const message = error?.name === 'NotAllowedError' || error?.name === 'AbortError'
                ? button.dataset.msgCancelled
                : error?.name === 'InvalidStateError'
                    ? button.dataset.msgDuplicate
                    : error?.name === 'SecurityError'
                        ? (button.dataset.msgMisconfigured || button.dataset.msgError)
                        : button.dataset.msgError;
            setStatus(button, message);
            setBusy(button, false);
            (canFocus(returnTo) ? returnTo : button).focus();
        }
    };

    // Enter in a text field (e.g. "Name for this key") submits a form even without a submit
    // button (implicit submission), which would post an empty credential (T-061). Where the
    // key button is the form's only action, Enter starts the key step instead. Forms with
    // their own submit button keep it; form.submit() after the ceremony fires no submit
    // event, so the real post isn't caught here.
    const interceptImplicitSubmit = (form, button) => {
        const field = form?.querySelector('[data-webauthn-credential]');
        if (!form || !field || form.querySelector('button[type="submit"], input[type="submit"]')) return;

        form.addEventListener('submit', (event) => {
            if (field.value !== '' || event.submitter) return;
            event.preventDefault();
            if (!button.disabled) run(button); // a ceremony already running: nothing more
        });
    };

    // The origins the server accepts keys from (data-allowed-origins on the element), compared
    // with this page's origin: null when it's accepted (or the list is unknown). Otherwise
    // { kind, allowed }: 'scheme' or 'port' when an accepted origin has this page's host but
    // another scheme (http/https) or port, so "go to <the same-looking address>" would only
    // confuse (T-091); 'host' (e.g. 127.0.0.1 vs localhost) with the first accepted origin (T-077).
    const originProblem = (el) => {
        let allowed;
        try {
            allowed = JSON.parse(el?.dataset.allowedOrigins || 'null');
        } catch {
            return null;
        }
        if (!Array.isArray(allowed) || allowed.length === 0 || allowed.includes(window.location.origin)) return null;

        const here = window.location;
        for (const origin of allowed) {
            let url;
            try {
                url = new URL(origin);
            } catch {
                continue;
            }
            if (url.hostname !== here.hostname) continue;
            return { kind: url.protocol !== here.protocol ? 'scheme' : 'port', allowed: url };
        }
        return { kind: 'host', allowed: allowed[0] };
    };

    const portOf = (url) => url.port || (url.protocol === 'https:' ? '443' : '80');

    // A message with :configured, :current, :current_scheme, :configured_scheme, :current_port
    // and :configured_port filled in (plain text; set with textContent, never as HTML).
    const fillOriginMessage = (template, allowed) => {
        const here = new URL(window.location.href);
        const values = {
            configured: allowed.origin,
            current: here.origin,
            configured_scheme: allowed.protocol.replace(':', ''),
            current_scheme: here.protocol.replace(':', ''),
            configured_port: portOf(allowed),
            current_port: portOf(here),
        };
        return (template || '').replace(/:(configured_scheme|current_scheme|configured_port|current_port|configured|current)\b/g, (m, key) => values[key]);
    };

    // The message for a scheme or port mismatch, from data-msg-wrong-scheme|port on the element.
    const mismatchMessage = (el, problem) => fillOriginMessage(
        problem.kind === 'scheme' ? el.dataset.msgWrongScheme : el.dataset.msgWrongPort,
        problem.allowed,
    );

    // "Go to <a>address</a> and try there": the server-rendered <template> next to the status
    // region, with its link pointed at the same page on the accepted origin. DOM methods only
    // (CSP, no innerHTML). Falls back to plain text without the template.
    const showWrongOrigin = (button, origin) => {
        const url = origin + window.location.pathname + window.location.search;
        const region = document.getElementById(button.dataset.status || '');
        const template = document.getElementById(`${button.dataset.status}-wrong-origin`);
        if (!region) return;
        if (!(template instanceof HTMLTemplateElement)) {
            region.textContent = url;
            return;
        }
        const content = template.content.cloneNode(true);
        const link = content.querySelector('[data-webauthn-origin-link]');
        if (link) {
            link.href = url;
            link.textContent = url;
        }
        region.replaceChildren(content);
    };

    const init = () => {
        // Choices that lead to a key ceremony (the set-up chooser): only where keys can work.
        if (window.isSecureContext && window.PublicKeyCredential && navigator.credentials) {
            // …and the line explaining why they're missing goes (T-042). At an address the
            // server won't accept keys from, a different line says where to go (T-077).
            document.querySelectorAll('[data-webauthn-unavailable]').forEach((el) => { el.hidden = true; });
            const note = document.querySelector('[data-webauthn-wrong-origin-note]');
            const noteProblem = note ? originProblem(note) : null;
            if (noteProblem) {
                // Same host, other scheme or port: explain the setting instead of "go to" (T-091).
                if (noteProblem.kind !== 'host') note.textContent = mismatchMessage(note, noteProblem);
                note.hidden = false;
            } else {
                document.querySelectorAll('[data-webauthn-option]').forEach((el) => { el.hidden = false; });
            }
        }

        document.querySelectorAll('[data-webauthn]').forEach((button) => {
            let problem = null;
            if (!window.isSecureContext) problem = button.dataset.msgInsecure;
            else if (!window.PublicKeyCredential || !navigator.credentials) problem = button.dataset.msgUnsupported;
            const originIssue = problem ? null : originProblem(button);

            const form = button.closest('form');
            if (problem || originIssue) {
                button.hidden = true;
                // Nothing to submit without a key, so hide fields like "Name for this key".
                form?.querySelectorAll('[data-webauthn-needs-support]').forEach((el) => { el.hidden = true; });
                if (originIssue?.kind === 'host') showWrongOrigin(button, originIssue.allowed);
                else if (originIssue) setStatus(button, mismatchMessage(button, originIssue));
                else setStatus(button, problem);
                return;
            }
            button.addEventListener('click', () => run(button));
            interceptImplicitSubmit(form, button);

            // autofocus is ignored on an element that was hidden when the page loaded, so
            // focus it here. aria-describedby reads any server error from the status region.
            const container = button.closest('[data-js-only]');
            if (container) container.hidden = false;
            if (button.hasAttribute('autofocus')) focusVisibly(button);

            // Once, after focus is on the button, so a cancel brings focus back to it. Not
            // re-run on a back/forward-cache restore (init only runs on a real load).
            if (button.dataset.webauthnAutostart === 'once' && button.dataset.webauthn === 'assert') {
                requestAnimationFrame(() => run(button, { auto: true }));
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
