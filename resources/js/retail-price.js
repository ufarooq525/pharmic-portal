// Keep invalid input visible for correction instead of silently changing the amount.
document.addEventListener('input', ({ target }) => {
    if (!target.matches('input[type=number][name$="_price"], input[type=number][name$="_price]"]')) return;
    const invalid = target.value && !/^\d*(?:\.\d{0,2})?$/.test(target.value);
    target.setCustomValidity(invalid ? 'Enter a price with up to two decimal places, for example 105.10.' : '');
});

// Preserve manual TP rates unless the operator explicitly requests the retail conversion.
document.addEventListener('click', event => {
    const button = event.target.closest('[data-use-retail]');
    if (!button) return;
    const { retail_price: retail, trade_price: trade } = button.form.elements;
    if (!retail.value || !retail.reportValidity()) {
        retail.focus();
        return;
    }
    const paisa = Math.round(retail.valueAsNumber * 100);
    trade.value = (Math.round(paisa * 85 / 100) / 100).toFixed(2);
    trade.dispatchEvent(new Event('input', { bubbles: true }));
    trade.focus();
});
