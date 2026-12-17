// Only the server posts matches. This is an in-form preview using remaining invoice balances.
export function refreshMatching(form) {
    const box = form?.querySelector('[data-matching]');
    if (!box) return;
    const claim = form.elements.type?.value && form.elements.type.value !== 'payment';
    box.hidden = box.disabled = Boolean(claim);
    const mode = form.elements.allocation.value;
    const manual = mode === 'manual';
    box.querySelector('[data-manual]').hidden = !manual;
    const paid = Math.round(Number((form.elements.amount || form.querySelector('[data-available]')).value) * 100);
    const date = form.elements.paid_on?.value;
    let applied = 0;
    let count = 0;
    for (const line of box.querySelectorAll('[data-billed]')) {
        const input = line.querySelector('input');
        line.hidden = Boolean(date && line.dataset.billed > date);
        input.disabled = line.hidden || !manual;
        if (line.hidden || mode === 'account') continue;
        const portion = manual ? Math.round(Number(input.value) * 100)
            : Math.min(paid - applied, Math.round(Number(input.max) * 100));
        if (portion > 0) {
            count++;
            applied += portion;
        }
    }
    const money = value => 'Rs ' + (value / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    box.querySelector('[data-match-info]').textContent = applied > paid
        ? 'Reduce the selected amounts by ' + money(applied - paid) + '.'
        : money(applied) + ' to ' + count + (count === 1 ? ' invoice' : ' invoices') + ' · ' + money(paid - applied) + ' stays on account.';
}

for (const event of ['input', 'change']) {
    document.addEventListener(event, e => refreshMatching(e.target.form));
}
