// Add/remove overseer rows on the department form.
(() => {
    'use strict';

    const init = () => {
        const container = document.getElementById('overseers');
        if (!container) return;

        const template = document.getElementById('overseer-row-template');
        const addBtn = document.querySelector('[data-add-overseer]');

        const nameField = (row) => row?.querySelector('input[name$="[name]"]');

        // Keep "Overseer N" legends and "Remove overseer N" names in step with the rows.
        const renumber = () => {
            container.querySelectorAll('.overseer-row').forEach((row, i) => {
                row.querySelectorAll('[data-overseer-number]').forEach((el) => {
                    el.textContent = String(i + 1);
                });
            });
        };

        addBtn?.addEventListener('click', () => {
            const index = parseInt(container.dataset.nextIndex || '0', 10);
            container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', index));
            container.dataset.nextIndex = String(index + 1);
            renumber();
            // A-26: put the user straight into the new row.
            nameField(container.lastElementChild)?.focus();
        });

        container.addEventListener('click', (event) => {
            if (!event.target.closest('[data-remove-overseer]')) return;

            const rows = container.querySelectorAll('.overseer-row');
            const row = event.target.closest('.overseer-row');
            if (rows.length > 1) {
                // A-26: focus would otherwise drop to the page; go to the row above, or to
                // "Add overseer" when the first row was removed.
                const previous = row.previousElementSibling;
                row.remove();
                renumber();
                (nameField(previous) || addBtn)?.focus();
            } else {
                // Keep at least one row visible; just clear it.
                rows[0].querySelectorAll('input').forEach((input) => {
                    input.value = '';
                });
                nameField(rows[0])?.focus();
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
