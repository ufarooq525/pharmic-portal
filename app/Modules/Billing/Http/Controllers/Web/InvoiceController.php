<?php

namespace App\Modules\Billing\Http\Controllers\Web;

use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Http\Requests\CancelInvoiceRequest;
use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Ledger\Support\Account;
use App\Support\Period;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController
{
    public function __construct(private readonly InvoiceRepository $invoices) {}

    /** The new-invoice form, and the month's invoices, return invoices and credit notes. */
    public function index(Request $request, ProductRepository $products): View
    {
        $period = Period::fromRequest($request);
        $allowed = $request->user()->visibleDistributorIds();
        $accounts = Account::all($allowed);
        $filter = Account::fromKey($request->query('account'), $allowed);

        return view('billing::index', [
            'period' => $period,
            'accounts' => $accounts,
            'filter' => $filter,
            'kind' => InvoiceKind::issuableFrom($request->query('kind')),
            'products' => $products->withCurrentRate()->where('is_active', true)->values(),
            'month' => $this->invoices->forMonth($period, $allowed, account: $filter),
            'issued' => ($id = session('issued_invoice')) ? Invoice::with('lines')->find($id) : null,
            'canIssue' => $request->user()->can('invoices.issue'),
            'canCancel' => $request->user()->can('invoices.cancel'),
        ]);
    }

    /** "Check figures" prices the lines without saving; "Issue" saves, numbers and posts it. */
    public function store(IssueInvoiceRequest $request, IssueInvoice $issue): RedirectResponse
    {
        $account = $request->account();

        try {
            if ($request->previewing()) {
                $lines = $this->invoices->price($request->lines(), $request->invoiceDate(), $request->kind());

                return back()->withInput()->with('invoice_preview', ['lines' => $lines, 'totals' => $this->invoices->totals($lines), 'to' => $account->name()]);
            }

            $invoice = $issue->handle($account, $request->invoiceDate(), $request->kind(), $request->lines(), $request->user(), $request->safe()->only(['reference', 'note']));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('invoices.index', ['period' => $invoice->period->format('Y-m'), 'kind' => $invoice->kind->value])
            ->with('issued_invoice', $invoice->id)
            ->with('status', "{$invoice->kind->label()} {$invoice->number} is issued to {$account->name()}: ".fmt_rs($invoice->total).'. Stock and the ledger are updated.');
    }

    public function cancel(CancelInvoiceRequest $request, Invoice $invoice, CancelInvoice $cancel): RedirectResponse
    {
        try {
            $note = $cancel->handle($invoice, $request->validated('reason'), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return back()->with('status', "{$invoice->number} is cancelled. Credit note {$note->number} reverses it in the ledger, and its stock movement is undone.");
    }

    /** A clean page to print or save as PDF. */
    public function print(Request $request, Invoice $invoice): View
    {
        abort_unless($request->user()->canSeeDistributor($invoice->distributor_id), 403);

        return view('billing::print', ['invoice' => $invoice->load(['lines', 'distributor', 'customer', 'issuedBy:id,name', 'creditNoteFor:id,number', 'creditNote:id,number,credit_note_for_id'])]);
    }
}
