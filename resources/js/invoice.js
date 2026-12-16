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
    if (!form.querySelector('[data-invoice-review]')) priceInvoice(form);
}

function missingField(form) {
    if (!form.elements.account.value) return 'Choose who to bill to see prices and taxes here.';
    if (!form.elements.issued_on.validity.valid) return 'Check the invoice date.';
    for (const [index, row] of [...form.querySelectorAll('#invoice-lines tr')].entries()) {
        if (!row.querySelector('select').value) return 'Choose a product on line ' + (index + 1) + '.';
        const [paid, free] = row.querySelectorAll('input[type=number]');
        if (!paid.validity.valid || !free.validity.valid || !(Number(paid.value) + Number(free.value) > 0)) {
            return 'Enter the quantity on line ' + (index + 1) + '. For free items only, enter 0 paid units.';
        }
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
    const missing = missingField(form);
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
            const response = await fetch(form.dataset.priceUrl, {
                method: 'POST', body, signal, redirect: 'error',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();
            if (signal.aborted || !form.isConnected) return;
            if (response.status === 422) {
                result.textContent = Object.values(data.errors || {}).flat()[0] || data.message;
                return;
            }
            if (!response.ok || !data.summary || !data.breakdown) throw new Error('Pricing unavailable');
            result.innerHTML = data.summary;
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
        if (!target.matches('#invoice-form [name]:not([name=reference],[name=note])')) return;
        // A number field also emits change on blur. Repricing then would remove the
        // Issue button between pointer-down and click, forcing a second click.
        if (type !== (target.matches('select') ? 'change' : 'input')) return;
        priceInvoice(target.form);
        if (type !== 'change' || !target.value) return;
        if (target.id === 'inv-account') {
            const product = target.form.querySelector('#invoice-lines select');
            if (!product.value && target.form.elements.issued_on.validity.valid) {
                requestAnimationFrame(() => focusPicker(product));
            }
        } else if (target.matches('#invoice-lines select')) {
            const units = target.closest('tr').querySelector('input[type=number]');
            requestAnimationFrame(() => {
                units.focus();
                units.select();
            });
        }
    });
}
