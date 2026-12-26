// Share page (/o/{token}) list/table toggle (T-095). The server renders the table with the
// list and the toggle `hidden`, so without JS only the table shows. Here we unhide the
// toggle, apply the remembered view and switch on click. State lives in aria-pressed and
// `hidden`; the choice is stored per browser (one for every share link).
const KEY = 'vsc.shareView';

function stored() {
    try {
        return localStorage.getItem(KEY) === 'list' ? 'list' : 'table';
    } catch {
        return 'table'; // storage blocked: still works for this visit
    }
}

function apply(group, view) {
    for (const button of group.querySelectorAll('[data-view]')) {
        button.setAttribute('aria-pressed', String(button.dataset.view === view));
    }
    for (const panel of document.querySelectorAll('[data-share-view-panel]')) {
        panel.hidden = panel.dataset.shareViewPanel !== view;
    }
}

function init() {
    const group = document.querySelector('[data-share-view-toggle]');
    if (!group) {
        return;
    }

    group.hidden = false;
    apply(group, stored());

    group.addEventListener('click', (event) => {
        const button = event.target.closest('[data-view]');
        if (!button || button.getAttribute('aria-pressed') === 'true') {
            return; // the pressed view stays: never neither
        }
        apply(group, button.dataset.view);
        try {
            localStorage.setItem(KEY, button.dataset.view);
        } catch {
            // not remembered; no error
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
