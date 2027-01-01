import assert from 'node:assert/strict';

// Run in the existing seeded screenshot session. Intercept all writes on this page.
export async function checkLedgerControls(page, base, period) {
    await page.route('**/*', route => {
        const request = route.request();
        if (request.method() === 'GET') return route.fallback();
        if (new URL(request.url()).pathname !== '/ledger/payments') return route.abort();
        return route.fulfill({ status: 422, json: { errors: { paid_on: ['Check the payment date.'] } } });
    });
    await page.goto(base + '/ledger?' + period);
    const rep = page.locator('#rep-ledger');
    const choice = rep.locator('option').nth(1);
    const name = await choice.innerText();
    const repId = await choice.getAttribute('value');
    await rep.click();
    const search = page.locator('.dropdown-input:visible');
    await search.fill('zzzz-no-such-rep');
    await page.locator('.no-results:visible').waitFor();
    await search.press('Escape');
    await search.waitFor({ state: 'hidden' });
    assert.equal(await rep.inputValue(), '');
    await page.locator('#rep-ledger + .ts-wrapper .ts-control').click();
    await search.fill(name);
    await page.locator('.ts-dropdown:visible .option.active').filter({ hasText: name }).waitFor();
    await search.press('Enter');
    assert.equal(await rep.inputValue(), repId);

    await page.goto(base + '/ledger?account=d:2&' + period);
    await page.locator('[data-drawer="#pay-form"]').first().click();
    const amount = page.locator('#dw-p-amount');
    await amount.fill('0');
    assert.equal(await amount.evaluate(input => input.reportValidity()), false);
    await page.locator('#drawer [data-inline-error]').waitFor();
    await amount.fill('1250.50');
    assert.equal(await amount.getAttribute('aria-describedby'), 'dw-amount-hint');
    assert.equal(await page.locator('#drawer [data-inline-error]').count(), 0);

    const type = page.locator('#dw-p-type');
    const collector = page.locator('#dw-p-collector');
    await type.selectOption('discount_claim');
    assert.equal(await collector.evaluate(el => new FormData(el.form).has(el.name)), false);
    await type.selectOption('payment');
    assert.equal(await collector.isEnabled(), true);
    const date = page.locator('#dw-p-date');
    await date.fill('31022026');
    await date.press('Tab');
    assert.equal(await date.inputValue(), '31-02-2026');
    assert.equal(await date.evaluate(el => el.validity.customError), true);
    assert.equal(await page.locator('#dw-p-date-value').inputValue(), '');
    await date.fill('15112026');
    await date.press('Tab');
    assert.equal(await page.locator('#dw-p-date-value').inputValue(), '2026-11-15');
    await page.locator('#drawer .receipt-fields button.btn-primary').click();
    await page.getByText('Check the payment date.', { exact: true }).waitFor();
    assert.equal(await date.evaluate(el => document.activeElement === el), true);
    assert.equal(await amount.inputValue(), '1250.50');
}
