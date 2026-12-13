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

    if (mode === 'hold') {
        const timer = setInterval(() => {
            fetch(heartbeatUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
            }).catch(() => {});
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
            await fetch(releaseUrl, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
            }).catch(() => {});
            window.location.reload();
        });
    }
})();
