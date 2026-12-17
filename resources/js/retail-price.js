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
