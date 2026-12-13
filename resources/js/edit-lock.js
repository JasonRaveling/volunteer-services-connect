// Concurrent-edit lock for the volunteer edit form (PLAN §6a).
// mode "hold": we own the lock — heartbeat to keep it, release on leave.
// mode "watch": someone else owns it — poll until it frees, then reload.
(() => {
    'use strict';

    const el = document.getElementById('edit-lock');
    if (!el) return;

    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const { mode, statusUrl, heartbeatUrl, releaseUrl } = el.dataset;

    const release = () => {
        // sendBeacon only POSTs, so spoof DELETE and carry the CSRF token in the body.
        const data = new FormData();
        data.append('_method', 'DELETE');
        data.append('_token', token);
        navigator.sendBeacon(releaseUrl, data);
    };

    // Show the "lost lock" message once (the container is a role="alert" live region)
    // and stop heartbeating: the lock belongs to someone else now.
    const showLost = (timer) => {
        clearInterval(timer);
        const box = document.querySelector('[data-edit-lock-lost]');
        const template = document.getElementById('edit-lock-lost-message');
        if (!box || !template || box.childElementCount) return;
        box.append(template.content.cloneNode(true));
        box.querySelector('[data-edit-lock-reload]')?.addEventListener('click', () => window.location.reload());
    };

    if (mode === 'hold') {
        const timer = setInterval(async () => {
            try {
                const res = await fetch(heartbeatUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
                });
                // {"ok":false}: someone else holds the lock. 401/419: signed out or the
                // session expired, so a save would fail too.
                const data = res.ok ? await res.json() : null;
                if ([401, 419].includes(res.status) || data?.ok === false) {
                    showLost(timer);
                }
            } catch (e) {
                // Network hiccup: keep trying on the next beat.
            }
        }, 60000);

        window.addEventListener('pagehide', () => {
            clearInterval(timer);
            release();
        });
    }

    if (mode === 'watch') {
        setInterval(async () => {
            try {
                const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!data.locked) {
                    window.location.reload();
                }
            } catch (e) {
                // ignore and keep polling
            }
        }, 20000);

        document.querySelector('[data-force-unlock]')?.addEventListener('click', async (event) => {
            event.target.disabled = true;
            // force=1: only this explicit admin action may remove someone else's lock.
            await fetch(`${releaseUrl}?force=1`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
            }).catch(() => {});
            window.location.reload();
        });
    }
})();
