// Keep a single set of fields and actions. Secondary cells expand inside their card.
export function setupCards(root) {
    for (const table of root.querySelectorAll('table[data-cards]')) {
        const labels = [...table.tHead.rows[0].cells].map(th => th.textContent.trim());
        const summary = table.dataset.cards.split(' ').map(i => i === 'last' ? labels.length : Number(i));
        for (const row of table.rows) {
            if (row.parentNode === table.tHead || row.cells.length < 2 || row.matches('.day-row')) continue;
            const cells = [...row.cells];
            cells.forEach((cell, i) => {
                if (i && !cell.querySelector('button, a.btn, [data-select-row]') && labels[i] !== 'Actions') {
                    cell.dataset.caption = labels[i];
                }
                const extra = !summary.includes(i + 1) && !cell.querySelector('input,select,textarea');
                if (extra && row.parentNode !== table.tFoot) cell.classList.add('extra-cell');
                if (cell.querySelector('form, [data-row-target]')) cell.classList.add('card-field');
            });
            if (!row.querySelector('.extra-cell')) continue;
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'card-details';
            toggle.setAttribute('aria-label', 'More details and actions');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.textContent = '⋯';
            toggle.addEventListener('click', () => {
                toggle.setAttribute('aria-expanded', String(row.classList.toggle('expanded')));
            });
            const holder = cells.find(c => !c.querySelector('[data-select-row]') && !c.classList.contains('extra-cell'));
            holder?.append(toggle);
        }
    }
    const form = root.querySelector('#invoice-form');
    if (!form) return;
    const issue = form.querySelector('[data-phone-issue]');
    const result = form.querySelector('[data-bill-result]');
    const sync = () => {
        const button = result.querySelector('button[value=issue]');
        issue.disabled = !button || button.disabled;
        issue.textContent = button?.textContent.trim() || (form.elements.kind.value === 'dummy' ? 'Save dummy' : 'Issue');
        form.querySelector('[data-phone-total]').textContent = result.querySelector('.bill-prices > div:last-child dd')?.textContent || '—';
    };
    // Forward the original button click so validation and confirmation stay identical.
    issue.addEventListener('click', () => result.querySelector('button[value=issue]')?.click());
    new MutationObserver(sync).observe(result, { subtree: true, childList: true, attributes: true, attributeFilter: ['disabled'] });
    sync();
}
