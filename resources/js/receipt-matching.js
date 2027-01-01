// Only the server posts matches. This is an in-form preview using remaining invoice balances.
export function refreshMatching(form) {
    const box = form?.querySelector('fieldset[data-matching]');
    if (!box) return;
    const claim = form.elements.type?.value && form.elements.type.value !== 'payment';
    const submit = form.querySelector('[data-record-receipt]');
    if (submit) submit.textContent = claim ? 'Record claim' : 'Record payment';
    box.hidden = box.disabled = Boolean(claim);
    if (claim) return;
    const mode = form.elements.allocation.value;
    const manual = mode === 'manual';
    box.querySelector('[data-manual]').hidden = !manual;
    const amount = form.elements.amount || form.querySelector('[data-available]');
    const paid = Math.round(Number(amount.value) * 100);
    const date = form.elements.paid_on?.value;
    const money = value => 'Rs ' + (value / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    let applied = 0;
    let count = 0;
    let eligible = 0;
    let invalid = false;
    for (const line of box.querySelectorAll('[data-billed]')) {
        const input = line.querySelector('input');
        line.hidden = Boolean(date && line.dataset.billed > date);
        input.disabled = line.hidden || !manual;
        if (line.hidden || mode === 'account') continue;
        eligible++;
        if (manual && !input.validity.valid) invalid = true;
        const portion = manual ? Math.round(Number(input.value) * 100)
            : Math.min(paid - applied, Math.round(Number(input.max) * 100));
        if (portion > 0) {
            count++;
            applied += portion;
        }
    }
    const info = box.querySelector('[data-match-info]');
    const preview = box.querySelector('[data-match-preview]');
    const ready = paid > 0 && amount.validity.valid && (!form.elements.paid_on || Boolean(date));
    preview.hidden = !ready || invalid || applied > paid;
    if (!preview.hidden) {
        box.querySelector('[data-invoice-count]').textContent = 'To ' + count + (count === 1 ? ' invoice' : ' invoices');
        box.querySelector('[data-applied]').textContent = money(applied);
        box.querySelector('[data-remaining]').textContent = money(paid - applied);
    }
    info.classList.toggle('text-warn', invalid || (ready && applied > paid));
    if (invalid) info.textContent = 'Use amounts from zero up to each invoice’s due amount, with at most two decimal places.';
    else if (!ready) info.textContent = 'Enter a valid payment amount and date to preview the split.';
    else if (applied > paid) info.textContent = 'Reduce the selected amounts by ' + money(applied - paid) + '.';
    else if (mode === 'account') info.textContent = 'You can match this payment to invoices later.';
    else if (!eligible) info.textContent = 'No open invoices on or before this payment date. ' +
        (manual ? 'Choose Keep on account or check the date.' : 'The payment will stay on account.');
    else if (manual) info.textContent = 'Enter an amount beside each invoice you want to pay. Leave the others blank.';
    else info.textContent = 'The oldest open invoices are paid first. Any extra stays on account.';
}

for (const event of ['input', 'change']) {
    document.addEventListener(event, e => refreshMatching(e.target.form));
}
