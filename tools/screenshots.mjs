// UI screenshots on demo data (database/seeders/DemoSeeder.php), for reviewing pull requests.
// Usage: BASE=http://127.0.0.1:8000 OUT=shots node tools/screenshots.mjs
// Each page is captured three ways: desktop light, desktop dark, and a 390 px phone (light).
import { chromium } from 'playwright';
import fs from 'node:fs';
import { checkLedgerControls } from './ledger-controls.mjs';

const BASE = process.env.BASE || 'http://127.0.0.1:8000';
const OUT = process.env.OUT || 'shots';
const P = 'period=2026-11';
const pages = [
    ['dashboard', `/dashboard?${P}`],
    ['sales-overview', `/sales?${P}`],
    ['sales-direct', `/sales?view=direct&${P}`],
    ['sales-analysis', `/sales/analysis?${P}`],
    ['invoices', `/invoices?${P}`],
    ['invoice-print', `/invoices/1/print`],
    ['inventory', `/inventory?${P}`],
    ['combined-inventory', `/inventory/combined?${P}`],
    ['products', `/inventory/products?${P}`],
    ['accounts-ledger', `/ledger?${P}`],
    ['distributor-accounts', `/ledger?type=distributor&${P}`],
    ['ledger', `/ledger?account=d:2&${P}`],
    ['ledger-payments', `/ledger?account=d:2&${P}&entry=payment&from=2026-11-01&to=2026-11-30`],
    ['reports-sales', `/reports/sales?${P}`],
    ['rep-ledger', `/ledger/direct?rep=1&${P}`],
    ['rep-activity', `/ledger/direct?rep=1&view=activity&${P}`],
    ['rep-sales', `/ledger/direct?rep=1&view=sales&${P}`],
    ['reports-summary', `/reports/summary?${P}&range=year`],
    ['reports-customers', `/reports/accounts?${P}&range=year`],
    ['reports-aging', `/reports/aging?${P}&range=year`],
    ['reports-stock', `/reports/stock?${P}&range=year`],
    ['reports-incentive', `/reports/incentive?${P}`],
    ['payroll', `/payroll?${P}`],
    ['uploads', `/imports?${P}`],
    ['customers', `/customers?${P}`],
    ['customers-filtered', `/customers?${P}&product=1`],
    ['supplier-ledger', `/ledger/suppliers?${P}`],
    ['salesman-cash', `/ledger/cash?${P}`],
    ['stock-edit', `/inventory?edit=1&${P}`],
    ['invoice-entry', `/invoices?new=1&${P}`],
    ['invoice-return', `/invoices?kind=return&${P}`],
    ['transfer-out', `/invoices?kind=transfer_out&${P}`],
];

import { checkWorkflowControls } from './workflow-controls.mjs';

fs.mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();

for (const [mode, viewport, theme] of [['light', { width: 1440, height: 900 }, 'light'], ['dark', { width: 1440, height: 900 }, 'dark'], ['phone', { width: 390, height: 844 }, 'light']]) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: mode === 'phone' ? 2 : 1 });
    await context.addInitScript((t) => { try { localStorage.setItem('pharmic-theme', t); } catch (e) {} }, theme);
    const page = await context.newPage();
    await page.goto(`${BASE}/login`);
    await page.fill('#email', 'owner@example.com');
    await page.fill('#password', process.env.SEED_OWNER_PASSWORD || 'change-me-now');
    await page.click('form[action$="/login"] button.btn-primary');
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 30000 });

    await checkWorkflowControls(page, BASE, P);
    for (const [name, path] of pages) {
        try {
            const response = await page.goto(BASE + path, { waitUntil: 'networkidle' });
            await page.waitForTimeout(300);
            await page.screenshot({ path: `${OUT}/${name}-${mode}.png`, fullPage: true });
            console.log(mode, name, response?.status());
        } catch (e) {
            console.log(mode, name, 'FAILED', e.message.split('\n')[0]);
        }
    }
    await checkLedgerControls(page, BASE, P);
    await context.close();
}
await browser.close();
