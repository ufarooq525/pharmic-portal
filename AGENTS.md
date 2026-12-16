# Pharmic LH distribution portal: context for coding agents

Read this file before changing anything. `README.md` covers setup, distributor file formats and
tests. Design notes are in `docs/plans/`, and the first audit is in `docs/AUDIT-2026-11-12.md`.

## Working rules (from the owner, Umer Farooq)

1. **Never deploy to production.** Production deploys only go through the `production` branch, after the owner
   approves. Open a pull request against `main` and stop there.
2. **Ask first** before changing business rules, calculations, permissions or the database schema.
   A new migration counts as a schema change.
3. **Small PRs.** One topic per PR. Reference audit or task IDs in the PR (for example R1, Q3, M5).
4. **Never test against live data.** Use local or seeded data (`DatabaseSeeder`, `DemoSeeder`).
5. **Keep the "Skyline" look.** Blue accent, light and dark mode. Don't restyle pages unless asked.
6. **Never handle secrets.** Don't type passwords, put credentials in code, or commit `.env`.
7. Skip anything marked as an open question until the owner answers it.

## What the app is

A private web portal for Pharmic LH, a pharmaceutical distribution company in Khyber Pakhtunkhwa,
Pakistan. It replaces their month-end Excel process. Live at https://pharmiclh.umerfarooqtech.com.
It went live for real use from **September 2026**.

Users:

- Office staff and accountants: not technical, on desktop.
- The owner (Super admin).
- Medical reps (MRs): mostly on phones, see only their own data.

## Tech

- Laravel 13 + Blade, PHP 8.4. MySQL in production, SQLite in tests and local demo.
- Vite + Tailwind. Tom Select for searchable dropdowns. flatpickr for dates.
- Pages load in place without full reloads (`resources/js/app.js`). The address bar shows only the
  path by design (`cleanAddress`), and the query string is kept internally.
- The repo is `github.com/ufarooq525/pharmic-portal`. Develop on `main`.

## Code layout and style

Modules live in `app/Modules/{Access, Billing, Catalog, Distribution, Imports, Ledger, Payroll, Sales}`.
Each module has its own Models, Actions, Repositories, Http (Controllers, Requests), Enums,
Resources/views, routes and Database/Migrations.

- **Controllers are thin.** They validate with a FormRequest, call an Action or a Repository, then
  return a view or a redirect.
- **FormRequests** extend `App\Support\Http\Requests\FormRequest` and declare
  `protected ?Permission $permission`. The permission check lives there.
- **Actions** extend `App\Support\Actions\Action`. Use `transaction()` for writes and `log()` for the
  activity log. Every change to data goes through an Action.
- **Repositories** are read-only queries. Avoid N+1 queries: `NoRepeatedQueriesTest` guards this.
- **Enums** use `App\Support\Enums\HasOptions`.
- `App\Support\Period` holds the working month. It is remembered in the `working_period` cookie.
- `App\Support\Company` holds the company details and logo. A `company_settings` row overrides
  `config('pharmic')`.
- Shared Blade components include `x-filter-bar`, `x-print-export`, `x-kpi` and `x-letterhead`.
- Blade: don't mix inline `@php(...)` and block `@php … @endphp` in the same file. Blade pairs them
  wrongly.

## Business rules (don't change without asking)

1. **Stock goes down only through the company's own invoices.**
   - Sale invoices reduce stock by units + bonus.
   - Transfer out reduces stock: expired, old or damaged goods. It is permission-based, needs a
     comment, is valued at trade price, and has no account and no tax.
   - Return invoices bring stock back.
   - "Receive stock" (supplier deliveries) adds stock.
   - `stock_movements` types: `opening`, `purchase`, `sale`, `return`, `adjustment`, `transfer_out`.
     Units are signed.
2. **Distributors' monthly customer-wise PDFs are for statistics and verification only.** They never
   touch stock, the ledger, invoice reports or incentive.
3. **Invoices**
   - Who they bill: a distributor, or a direct customer. Direct customers sit under the "Direct
     sales" distributor (`is_direct`).
   - Prices come from each product's dated rates: trade price, Ex-FP, cost, sales tax %, WHT %,
     incentive % and bonus scheme.
   - Every invoice names the MR it counts for. "No medical rep" is allowed and gets flagged.
   - Bonus units leave stock and earn no incentive. They are free by default, or charged at a bonus
     price. A line with 0 units and only bonus is a "Bonus item".
   - Invoices are never deleted. Cancelling one issues a credit note that reverses it.
   - Numbering: `INV-YYMM-0001`, `RET-` (return), `CN-` (credit note), `TO-` (transfer out).
4. **MR incentive** = invoice Ex-FP value × the product's incentive % on the invoice date. Returns
   and credit notes take it back.
5. **MR payroll** = base salary + incentive + allowance − deductions.
6. **Ledger**, per account: opening balance + invoices (incl. both taxes) − returns − credit notes −
   payments − claims.
   - Account keys: `d:{distributor id}` is a distributor's own invoices (customer_id null).
     `c:{customer id}` is a direct customer.
   - The statement mirrors the distributors' own ledger book: Dr/Cr running balance and a totals row.
7. **Customers and MRs.** Each customer has one MR. Bulk assign is available.
8. **Month close** is permission-based and locks that month. Reopening needs a reason.

## Reports (`app/Modules/Sales`)

Reports are built from invoices, not from distributor files.

- **`ReportType`** (enum) lists the ten reports:
  - Summary, By product, By customer, By medical rep, By month, Invoice list
  - Bonus, Sales tax & WHT, Money owed by age, Stock movement
- **`ReportRange`** sets the dates: this month, last month, quarter, year, financial year (Jul–Jun)
  or custom from–to. Ranges count from the working month and go by `COALESCE(issued_on, period)`.
- **`ReportRepository::build()`** produces every report. Filters: `account` (`d:`/`c:` key),
  `product`, `rep`.
- Choices are remembered in the `report_choices` cookie. Every report has Print/PDF and CSV export.
- Money owed by age must equal the Ledger balance. Stock movement closing stock must equal the sum of
  the stock movements. `ReportsTest` checks both.
- Sales overview is a separate page with its own month filters (`SalesOverviewRequest`).

## Roles

The role alone decides access. Users can be limited to chosen distributors
(`visibleDistributorIds()`).

| Role | Access |
|---|---|
| Super admin | Everything |
| Accountant | Also cancels invoices and closes months |
| Salesman | Customers, invoices, payments and the ledger |
| Medical rep | Own data only |

A report that shows data from another page needs that page's permission. Money owed by age needs
`ledger.view`, and Stock movement needs `stock.view`.

## Tests and checks

```bash
php artisan test                 # feature + unit tests (SQLite)
php artisan view:cache           # then `php -l` the compiled views to catch Blade errors
vendor/bin/pint                  # code style
```

- Pull requests run `.github/workflows/checks.yml`, which runs the tests and takes light and dark
  demo-data screenshots (`tools/screenshots.mjs`).
- Add a feature test for every new behaviour.
- Local demo: migrate, then seed `DatabaseSeeder` and `DemoSeeder` on SQLite.

## Deploys (for reference only: agents don't run these)

- `.github/workflows/production.yml` is started by hand on `main` after the owner approves.
- It commits a build to the `production` branch, and Hostinger pulls that branch every 5 minutes.
- `deploy/hostinger.sh` runs `migrate` on the server.

## Live state (as of 16 Dec 2026)

- **Data:** test data was cleared for the September 2026 go-live.
  - Opening balances: Rs 100,000 for each of the 7 distributors (Rs 700,000 in total).
  - Starting stock: 3,000 units of each of the 12 products, from 1 Sep 2026.
- **Merged PRs:**
  - #3–#7: UI/UX audit fixes.
  - #8: dropdown fix.
  - #9: Company settings and logo.
  - #10: go-live changes (invoice line validation, Add product, remembered month).
  - #11: Reports redesign.
- **Still open:**
  - Q16: 403 errors from the hosting bot check.
  - Undo after bulk MR assign.
  - MR base salary and phone numbers still to be added.
  - The client fills in the company details on Company settings.
