// Add/remove overseer rows on the department form.
(() => {
    'use strict';

    const init = () => {
        const container = document.getElementById('overseers');
        if (!container) return;

        const template = document.getElementById('overseer-row-template');
        const addBtn = document.querySelector('[data-add-overseer]');

        addBtn?.addEventListener('click', () => {
            const index = parseInt(container.dataset.nextIndex || '0', 10);
            container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', index));
            container.dataset.nextIndex = String(index + 1);
        });

        container.addEventListener('click', (event) => {
            if (!event.target.closest('[data-remove-overseer]')) return;

            const rows = container.querySelectorAll('.overseer-row');
            if (rows.length > 1) {
                event.target.closest('.overseer-row').remove();
            } else {
                // Keep at least one row visible; just clear it.
                rows[0].querySelectorAll('input').forEach((input) => {
                    input.value = '';
                });
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
