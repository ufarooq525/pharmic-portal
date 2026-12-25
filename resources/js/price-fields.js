// Keep invalid input visible for correction instead of silently changing the amount.
document.addEventListener('input', ({ target }) => {
    if (!target.matches('input[type=number][name$="_price"], input[type=number][name$="_price]"]')) return;
    const invalid = target.value && !/^\d*(?:\.\d{0,2})?$/.test(target.value);
    target.setCustomValidity(invalid ? 'Enter a price with up to two decimal places, for example 105.10.' : '');
});

// Preview only: trade price less cost. Subtract whole paisa so the result agrees with the saved per-pack prices.
const money = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
document.addEventListener('input', ({ target }) => {
    if (!target.matches('input[name=trade_price], input[name=cost_price]') || !target.form) return;
    const fields = target.form.elements;
    const output = Array.from(fields).find(field => field.hasAttribute('data-pack-profit'));
    if (!output) return;
    const price = fields.trade_price;
    const cost = fields.cost_price;
    const valid = [price, cost].every(field => field.validity.valid && field.valueAsNumber > 0);
    const profit = (Math.round(price.valueAsNumber * 100) - Math.round(cost.valueAsNumber * 100)) / 100;
    output.value = valid ? (output.closest('td') ? '' : 'Rs ') + money.format(profit) : '—';
    output.classList.toggle('text-bad', valid && profit < 0);
});
