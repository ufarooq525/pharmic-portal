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
   - "Receive stock" (supplier deliveries) adds stock, with an optional batch number and expiry per line.
   - **Batches:** an invoice line takes the earliest-expiry batch in stock unless staff pick another. A line
     bigger than its batch is split across batches on issue, with the money shared so the total doesn't
     change. Expired batches are flagged red, not blocked. "Expires soon" = within 3 months.
   - `stock_movements` types: `opening`, `purchase`, `sale`, `return`, `adjustment`, `transfer_out`.
     Units are signed.
2. **Distributors' monthly customer-wise files never touch stock or the ledger.** Since December 2026 they
   do count for sales, profit and (from the per-pack start month) incentive:
   - **Sales total** = direct customers' invoices + the distributors' customer-wise files less 10%
     (`DistributorDiscount`). Invoices *to* distributors are "Shipped to distributors": they move stock and
     the ledger but are not sales.
   - **Gross profit** = net trade price − cost everywhere; margin on net trade price.
3. **Invoices**
   - Who they bill: a distributor, or a direct customer. Direct customers sit under the "Direct
     sales" distributor (`is_direct`).
   - Prices come from each product's dated rates: trade price, Ex-FP, cost, sales tax %, WHT %,
     incentive %, per-pack incentive, salesman per pack, rep target and bonus scheme.
   - Each line has its own TP discount %; the invoice-wide % is a shortcut that fills every line.
   - Every invoice names the MR it counts for. "No medical rep" is allowed and gets flagged.
   - Bonus units leave stock and earn no incentive. They are free by default, or charged at a bonus
     price. A line with 0 units and only bonus is a "Bonus item".
   - Invoices are never deleted. Cancelling one issues a credit note that reverses it.
   - Numbering: `INV-YYMM-0001`, `RET-` (return), `CN-` (credit note), `TO-` (transfer out).
4. **MR incentive.** Before the per-pack start month (`IncentiveBasis`, set on Rep payroll → Per-pack preview;
   **not set yet**): invoice Ex-FP value × the product's incentive % on the invoice date; returns and credit
   notes take it back. From that month the incentive is that % **plus** per pack on direct invoices and
   distributor files, credited through customer/product rep assignments. Invoices to distributors keep
   their rep and earn the %. The payslip shows both parts. Reports that span the start month use each
   month's own basis.
   - **Salesmen** are assigned per customer and product and earn their own dated per-pack rate (report only
     for now).
   - **Rep targets** (boxes + amount per product per month) are paid: incentive = % + per pack + target bonus
     (once per product per month, on the per-pack lines; owner decision 31 Dec 2026, #94).
5. **MR payroll** = base salary + incentive + allowance − deductions.
6. **Ledger**, per account: opening balance + invoices (incl. both taxes) − returns − credit notes −
   payments − claims.
   - Account keys: `d:{distributor id}` is a distributor's own invoices (customer_id null).
     `c:{customer id}` is a direct customer.
   - The statement mirrors the distributors' own ledger book: Dr/Cr running balance and a totals row.
   - The accounts list, the invoice form ("Outstanding today") and the "Today" line show today's balance. A
     statement for an earlier period shows the balance on its last day and says so ("Outstanding on 30 Nov").
7. **Customers and MRs.** Each customer has an MR, with per-product overrides. Bulk assign (with undo) is
   available.
9. **Salesman cash.** Cash payments a salesman collected stay in their hands until a daily cash challan is
   marked received by the office (`ledger.remove`). Bank and cheque payments never go on a challan.
10. **Salesman pay.** Salesmen are users with the Salesman role. Their per-pack incentive (rule 4) is paid on
   Rep payroll → Salesmen and recorded in `salesman_payments`: up to what is due, never in a closed month. The
   amount earned is not frozen; a file confirmed later shows as due. No salary or PF for salesmen.
8. **Month close** is permission-based and locks that month. Reopening needs a reason.

## Reports (`app/Modules/Sales`)

Most reports are built from invoices. Summary, Profit, Customer-wise, By medical rep (per-pack months) and
the Home and Sales overview sales totals also use the confirmed distributor files (rule 2). Everything
counts documents by the date they were issued: a credit note counts in the month it was issued.

- **`ReportType`** (enum) lists the reports:
  - Summary, Profit, By product, By customer, By medical rep, Customer-wise, By month, Invoice list
  - Bonus, Sales tax & WHT, Money owed by age, Stock movement
  - Rep performance and Distributor sales are separate pages linked from the same tabs.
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

## Live state (as of 29 Dec 2026)

- **Data:** real use since the September 2026 go-live.
- **Deployed:** `main` up to #110 (production build `0409277`, 1 January 2027). All migrations have run on production.
- **Merged PRs:**
  - #3–#11: UI/UX audit fixes, Company settings, go-live changes, Reports redesign.
  - #12–#48: Lotvia UI and phases 1–6 (direct customers, per-pack preview, payroll and PF, payment
    matching, profit reports, offline drafts, supplier ledger, distributor stock).
  - #49–#58: the client's December notes: totals and claims, Ex-FP stock value, supplier total,
    Customer-wise tab, rep ledger, rep targets, combined inventory, per-pack switch, salesman
    assignment, per-line discount.
  - #59–#61, #64: sales total and profit on net trade price (direct + files less 10%).
  - #62: salesman cash ledger and challans. #63, #66: batches and expiry, auto-split.
  - #65: per-pack incentive in reports. #67: Sales overview counts by issue date.
  - #69: batch expiry shown in the date picker; per-pack wording on payroll and Rep performance.
  - #70: on By medical rep, packs with no rep earn nothing, so the total equals payroll.
  - #71: Q16 marked not reproducible. #72: salesman payments (Rep payroll → Salesmen, `salesman_payments`).
  - #73: statement balance names its date. #74: invoice form shows the account's balance today.
  - #75: City / area filter on the Accounts ledger list.
  - #77: AGENTS.md still-open list as setup steps (salesmen on live). #78: Customers → All customers tab
    (direct + distributor together; with a medical rep chosen, all their sales customer by customer).
  - #79: AGENTS.md live state for #77–#78. #80: Supplier ledger → All suppliers tab
    (`/ledger/suppliers/all`): a line per supplier and every delivery and payment by date, each figure
    from that supplier's own statement.
  - #81: compact invoice PDF (blocks side by side; rep per line only when lines differ; 0% tax rates
    hidden). A 12-line invoice fits one A4 page; `DocumentPdfTest` checks the page count.
  - #82: live state for #79–#83. #83: invoices always print the Discount column (0.00 / 0% when none; not on
    transfers out). A 12-line invoice with a discount still fits one page.
  - #84: Rep performance → "Credit to current reps" (`CreditFileSalesToCurrentReps`, `POST /imports/credit-reps`,
    `imports.confirm`, open months only). File lines confirmed before their customer had a rep (`rep_source =
    'unassigned'`) go to the customer's current rep, product rep first; credited, `review` and legacy lines
    stay. #85: this live state. #92: legacy lines (no `rep_source`, no rep: files confirmed before 17 Dec 2026,
    such as November's) are credited too.
  - #86: from the per-pack start month, incentive = invoice % + per pack (no longer per pack instead of the
    %). Payslip: "Incentive % by invoice account" and "Per-pack incentive", each with a subtotal. Invoices to
    distributors keep their rep. Per-pack preview shows Incentive %, Per pack and Total. #87: this live state.
  - #88: the Direct customers download (PDF / Excel) has Current balance and Balance status, for users with
    `ledger.view`, from the same ledger position as the page.
  - #89: Medical rep ledger → "Due by customer": every direct customer the rep invoiced, due on the rep's
    invoices (adds up to the rep's Due), unpaid invoices, oldest unpaid and days, last payment; in the PDF.
    Each customer opens a ledger with that rep (`ledger.rep-customer`,
    `/ledger/direct/reps/{rep}/customers/{customer}`, `RepCustomerLedger`): the rep's invoice shares, matched
    receipts and credit notes with a running balance, a PDF, and the customer's balance split by rep plus what
    stays on the account (opening, unmatched payments, claims). #90: this live state.
  - #94: payroll, payslip ("Product targets reached"), Home and reports add the product target bonus
    (`RepTargets` via `IncentiveRepository`, `target_incentive`). Not split by account in reports.
  - #95: table PDFs (`PdfDocument::table`) size columns to content, right-align numeric headings, show amounts
    as 1,234.50 (codes, phones and counts as written).
  - #96: Inventory → Correct starting stock: "Closing (count)" saves a physical count; the difference is a
    `stock_movements` `adjustment` with note "Stock count" (month end, or today), refused in closed months.
  - #98: Accounts ledger (direct customers) has Medical rep and Salesman columns (`AccountDirectory::people`:
    the customer's rep, product reps marked "(some products)", salesmen from product salesman timelines).
  - #99: any distributor file can take a Sales & Stock report for the distributor's stock, also after
    confirming (`AttachStockReport`). Only distributors with allocated bonus are refused once confirmed.
  - #100: payslip lines have "How it adds up" (per product: units, sales, rate, amount, for % and per pack).
    The per-pack preview shows each line's incentive % and amount and has a Medical rep filter.
  - #101: Inventory → Edit stock: Opening, In, Out and Closing are editable per product (`CorrectProduct`,
    each sent with `*_was`). Changes are adjustments for the difference: Opening sets the starting stock in
    the starting month, later an "Opening correction" on the previous month's last day (refused if that month
    is closed); "In correction" / "Out correction" on the count day (shown in their own column); Closing a
    "Stock count", applied last.
  - #103: product grid files (`MatrixParser`): the first row on a new page that repeats the previous page's last
    customer row (same figures) completes that customer's wrapped name instead of adding a customer (Hamdan,
    Dec 2026: "ABUBAKAR M/S PURANA" / "SABZI MANDI").
  - #104: file review: the Medical rep column is a dropdown (`customers.assign`, file not confirmed). A
    register customer gets the rep at once (`AssignCustomerRep`). A new customer keeps it as `rep_id` in the
    import's `customers` JSON, and `ConfirmImport` assigns it when creating the customer, before crediting lines.
  - #106: background saves (`data-ajax`, drawer) show the server's JSON `message` for a refused save (e.g. 423
    from `MonthClosedException`) instead of "Something went wrong". Inventory → Edit stock: Opening is read-only
    when last month is closed (outside the product's starting month), with a note to count in Closing or reopen.
  - #107: Inventory → Edit stock has a folded "How to correct stock" note (In/Out/Closing, why Opening is grey;
    for `months.close` users, reopen last month via its Closing checklist link, fix Opening, close again).
  - #109: owner decision 1 Jan 2027: the **Owner only** may change **inventory stock** in a closed month without
    reopening it, with a required reason (`closed_reason`). The month stays closed; the movement note carries the
    reason ("… · after closing: reason") and the log entry is "Changed closed month stock" with old → new
    figures. Staff still see Opening locked; invoices, payments, payroll and files stay locked for everyone.
  - #110: supplier ledger: each payment row has Edit (`ledger.remove`): correct date, amount, reference, or
    remove it (`EditSupplierPayment`). Old and new months must be open; logged as "Edited supplier payment" /
    "Removed supplier payment" with the old figures.
- **Still open:**
  - Rep target eligibility for incentive (a rep earns incentive only on reaching the Rs target at Ex-FP):
    raised in December 2026, questions not answered yet. Not started.
  - Rep ledgers count only receipts matched to invoices: staff should match payments when recording them, or
    the rep's due stays high and the money shows as unmatched on the account.
  - Choose the month medical reps start being paid per pack on top of the % (Rep payroll → Per-pack
    preview). Until then pay is the % only.
  - The client enters the reps' base salaries and phone numbers.
  - The client fills in the company details on Company settings.
  - Set up salesmen on live: create them in Users & roles, assign them under Customers → Salesmen, and set
    each product's salesman rate.
  - Q16 (403 errors from the hosting bot check): not reproducible as of 26 Dec 2026. Browsers, scripts, link
    previews, a cloud address and a 40-request burst all got through; only a fake Googlebot is refused (normal
    CDN check). If it returns: the app's own 403 says "You don't have permission…" (fix the role); a plain
    Hostinger page is the bot check (hPanel setting, owner only). Ask for the time, page and network.
  - November 2026 file sales show File TP 0 for every rep: the files were confirmed before their new customers
    had reps. After deploying #84: reopen November, give every November file customer a rep, press Credit to
    current reps on Rep performance (November, Month), check File TP, close November again.
  - Supplier ledger, Medicom supirior: is its Rs 100,000 opening money we owed them or an advance we paid?
    Asked the client 28 Dec 2026. Receipts #4 (30 Nov) and #10 (26 Dec) are separate deliveries, not
    duplicates. If owed: nothing to change (Rs 440,000 owed on 31 Dec). If advance: every Medicom balance
    drops by Rs 200,000. A supplier's opening can't be edited in the app, so ask the owner whether to fix
    the record once or add an edit control.
