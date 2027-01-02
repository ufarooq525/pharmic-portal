import assert from 'node:assert/strict';

// Exercise the existing demo session without issuing documents or receiving stock.
export async function checkWorkflowControls(page, base, period) {
    const readOnly = route => route.request().method() === 'GET' ? route.fallback() : route.abort();
    await page.route('**/*', readOnly);
    try {
        const visit = async path => {
            const response = await page.goto(base + path + period);
            assert.equal(response.status(), 200, path);
            assert.equal(new URL(page.url()).pathname, path.split('?')[0]);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), path);
        };
        await visit('/ledger/suppliers?');
        await visit('/ledger/cash?');
        await visit('/inventory?edit=1&');
        const opening = page.locator('input[name=opening]').first();
        assert.ok(await opening.evaluate(field => field.form?.elements.namedItem('opening_was') != null));
        await visit('/inventory?');
        await page.locator('#main [data-drawer="#receive"]').first().click();
        const drawer = page.locator('#drawer');
        const units = drawer.locator('[data-stock-rows] input[name$="[units]"]').first();
        await units.fill('12');
        await drawer.locator('[value=csv]').check();
        assert.ok(await units.isDisabled());
        assert.ok(await drawer.locator('#dw-r-file').isEnabled());
        await drawer.locator('[value=manual]').check();
        assert.equal(await units.inputValue(), '12');
        assert.ok(await units.isEnabled());
        assert.ok(await drawer.locator('#dw-r-file').isDisabled());

        await visit('/invoices?new=1&');
        const editor = page.locator('#new-invoice');
        const pick = kind => editor.locator('.bill-kind').filter({ has: page.locator('[value="' + kind + '"]') }).click();
        const reference = editor.locator('#inv-ref');
        await reference.fill('Demo order');
        await pick('transfer_out');
        assert.ok(await editor.locator('#inv-account').isDisabled());
        assert.ok(await editor.locator('#inv-rep').isDisabled());
        assert.ok(await editor.locator('#inv-note').evaluate(input => input.required));
        await pick('return');
        assert.ok(await editor.locator('#inv-account').isEnabled());
        assert.ok(await editor.locator('#inv-rep').isEnabled());
        assert.equal(await editor.locator('#inv-note').evaluate(input => input.required), false);
        await pick('invoice');
        await editor.locator('summary.invoice-summary').click();
        await page.locator('#bill-search').waitFor();
        await page.locator('#main [data-start-bill="invoice"]').first().click();
        await reference.waitFor();
        assert.equal(await reference.inputValue(), 'Demo order');
    } finally {
        await page.unroute('**/*', readOnly);
    }
}
