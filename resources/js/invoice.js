// Incomplete drafts never leave the browser. Only the read-only pricing endpoint
// receives automatic requests, and a changed line immediately retires the old quote.
const pending = new WeakMap();

export function focusPicker(field) {
    if (field.tomselect) field.tomselect.focus();
    else field.focus({ preventScroll: true });
    if (!field.value) field.tomselect?.open();
}

export function setupInvoice(root) {
    const form = root.querySelector('#invoice-form');
    if (!form || !window.fetch || !window.AbortController) return;
    form.querySelector('[data-preview-action]').hidden = true;
    // Closing the editor keeps this page's unsaved fields available to resume.
    const editor = form.closest('.invoice-editor');
    editor?.addEventListener('toggle', () => {
        if (!editor.open) editor.classList.add('has-draft');
    });
    if (!form.querySelector('[data-invoice-review]')) priceInvoice(form);
}

function missingField(form, transfer) {
    if (!transfer && !form.elements.account.value) return 'Choose who to bill to see prices and taxes here.';
    if (!form.elements.issued_on.validity.valid) return 'Check the invoice date.';
    if (transfer && !form.elements.note.value.trim()) return 'Enter a reason for transferring stock out.';
    if (![...form.querySelectorAll('#invoice-lines select')].some(select => select.value)) return 'Choose a product.';
}

// Laravel numbers rows in display order, including blanks between filled lines.
function showLineErrors(form, errors) {
    const rows = form.querySelectorAll('#invoice-lines tr');
    for (const [key, messages] of Object.entries(errors || {})) {
        const match = key.match(/^lines\.(\d+)\.(\w+)$/);
        const row = match && rows[match[1]];
        if (!row || row.querySelector('[data-line-error-js]')) continue;
        const note = document.createElement('p');
        note.className = 'field-error mt-1.5';
        note.dataset.lineErrorJs = '';
        note.id = 'line-' + match[1] + '-js-error';
        note.textContent = messages[0];
        row.querySelector('td').append(note);
        const field = row.querySelector('[name$="[' + match[2] + ']"]');
        field?.setAttribute('aria-invalid', 'true');
        field?.setAttribute('aria-describedby', note.id);
    }
}

export function priceInvoice(form) {
    if (form?.id !== 'invoice-form' || !window.fetch || !window.AbortController) return;
    pending.get(form)?.abort();
    pending.delete(form);
    const result = form.querySelector('[data-bill-result]');
    const details = form.querySelector('[data-bill-breakdown]');
    const retry = form.querySelector('[data-preview-action]');
    retry.hidden = details.hidden = true;
    details.querySelector('div').replaceChildren();
    form.querySelectorAll('[data-last-sale]').forEach(note => { note.textContent = ''; });
    form.querySelectorAll('[data-line-error-js], [data-line-error]').forEach(note => {
        const field = form.querySelector('[aria-describedby="' + note.id + '"]');
        field?.removeAttribute('aria-invalid');
        field?.removeAttribute('aria-describedby');
        note.remove();
    });
    const transfer = form.elements.kind.value === 'transfer_out' || !!form.querySelector('[data-transfer="1"]:checked');
    const missing = missingField(form, transfer);
    result.textContent = missing || 'Calculating total…';
    if (missing) return;

    const controller = new AbortController();
    const { signal } = controller;
    pending.set(form, controller);
    const timer = setTimeout(async () => {
        if (!form.isConnected) return;
        const timeout = setTimeout(() => controller.abort('timeout'), 12000);
        try {
            const body = new FormData(form);
            body.set('action', 'preview');
            const response = await fetch(transfer ? form.dataset.transferUrl : form.dataset.priceUrl, {
                method: 'POST', body, signal, redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();
            if (signal.aborted || !form.isConnected) return;
            if (response.status === 422) {
                showLineErrors(form, data.errors);
                result.textContent = Object.values(data.errors || {}).flat()[0] || data.message;
                return;
            }
            if (!response.ok || !data.summary || !data.breakdown) throw new Error('Pricing unavailable');
            result.innerHTML = data.summary;
            form.querySelectorAll('#invoice-lines [data-last-sale]').forEach(note => {
                const id = note.closest('tr').querySelector('select').value;
                note.textContent = data.history?.[id] || '';
            });
            if (!transfer && form.elements.medical_rep && !form.elements.medical_rep.value) {
                result.querySelector('[value=issue]').disabled = true;
                result.querySelector('.text-warn')?.remove();
                result.insertAdjacentHTML('beforeend', '<p class="text-sm text-warn">Choose a medical rep or select No medical rep.</p>');
            }
            details.querySelector('div').innerHTML = data.breakdown;
            details.hidden = false;
        } catch {
            if ((signal.aborted && signal.reason !== 'timeout') || !form.isConnected || pending.get(form) !== controller) return;
            result.textContent = 'Could not update the total. Check the figures before issuing.';
            retry.hidden = false;
        } finally {
            clearTimeout(timeout);
        }
    }, 240);
    signal.addEventListener('abort', () => clearTimeout(timer), { once: true });
}

for (const type of ['input', 'change']) {
    document.addEventListener(type, ({ target }) => {
        if (!target.matches('#invoice-form [name]:not([name=reference])')) return;
        // A number field also emits change on blur. Repricing then would remove the
        // Issue button between pointer-down and click, forcing a second click.
        if (type !== (target.matches('select') ? 'change' : 'input')) return;
        if (target.name === 'note' && !target.form.querySelector('[data-transfer="1"]:checked')) return;
        priceInvoice(target.form);
        if (type !== 'change' || !target.value) return;
        if (target.id === 'inv-account') {
            const product = target.form.querySelector('#invoice-lines select');
            if (!product.value && target.form.elements.issued_on.validity.valid) {
                requestAnimationFrame(() => focusPicker(product));
            }
        } else if (target.matches('#invoice-lines select')) {
            const units = target.closest('tr').querySelector('input[name$="[units]"]');
            requestAnimationFrame(() => {
                units.focus();
                units.select();
            });
        }
    });
}

// Reuse the automatic blank line. Never submit the bill on Enter in Bonus.
document.addEventListener('keydown', event => {
    if (event.key !== 'Enter' || event.isComposing || !event.target.matches('#invoice-lines input[name$="[bonus]"]')) return;
    event.preventDefault();
    const row = event.target.closest('tr');
    if (!row.nextElementSibling) event.target.form.querySelector('[data-add-row="#invoice-lines"]').click();
    const next = row.nextElementSibling?.querySelector('select');
    if (next) focusPicker(next);
});
