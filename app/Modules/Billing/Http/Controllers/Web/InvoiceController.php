<?php

namespace App\Modules\Billing\Http\Controllers\Web;

use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\IssueTransferOut;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Http\Requests\CancelInvoiceRequest;
use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Billing\Http\Requests\TransferOutRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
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
    public function index(Request $request, ProductRepository $products, MedicalRepRepository $reps): View
    {
        $period = Period::fromRequest($request);
        $allowed = $request->user()->visibleDistributorIds();
        $accounts = Account::all($allowed);
        $filter = Account::fromKey($request->query('account'), $allowed);

        return view('billing::index', [
            'period' => $period,
            'accounts' => $accounts,
            'filter' => $filter,
            'kind' => $this->kindFrom($request->query('kind'), $request->user()->can('invoices.transfer_out')),
            'products' => $products->withCurrentRate()->where('is_active', true)->values(),
            'reps' => $reps->active(),
            // A direct customer's own rep, picked for them on the form.
            'customerReps' => $reps->repOfCustomers($accounts->filter->isDirectCustomer()->map(fn ($a) => $a->customer->id)->values()->all()),
            'lastReps' => $this->invoices->lastRepByDistributor($allowed),
            // "Duplicate" on an invoice in the list starts a new one with its bill-to, rep and lines (M2).
            'duplicate' => ($dup = $request->integer('duplicate')) ? Invoice::with('lines')->where('kind', 'invoice')
                ->when($allowed !== null, fn ($q) => $q->whereIn('distributor_id', $allowed))->find($dup) : null,
            'month' => $this->invoices->forMonth($period, $allowed, account: $filter),
            'issued' => ($id = session('issued_invoice')) ? Invoice::with('lines')->find($id) : null,
            'canIssue' => $request->user()->can('invoices.issue'),
            'canTransferOut' => $request->user()->can('invoices.transfer_out'),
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

            $invoice = $issue->handle($account, $request->invoiceDate(), $request->kind(), $request->lines(), $request->user(), $request->details());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('invoices.index', ['period' => $invoice->period->format('Y-m'), 'kind' => $invoice->kind->value])
            ->with('issued_invoice', $invoice->id)
            ->with('status', "{$invoice->kind->label()} {$invoice->number} is issued to {$account->name()}: ".fmt_rs($invoice->total).'. Stock and the ledger are updated.');
    }

    /** A transfer out: "Check figures" prices it without saving; "Issue" saves it and takes the stock out. */
    public function storeTransferOut(TransferOutRequest $request, IssueTransferOut $issue): RedirectResponse
    {
        try {
            if ($request->previewing()) {
                $lines = $this->invoices->priceTransferOut($request->lines(), $request->transferDate());

                return back()->withInput()->with('invoice_preview', ['lines' => $lines, 'totals' => $this->invoices->totals($lines), 'to' => 'the transfer out']);
            }

            $invoice = $issue->handle($request->transferDate(), $request->lines(), $request->comment(), $request->user(), $request->validated('reference'));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('invoices.index', ['period' => $invoice->period->format('Y-m'), 'kind' => $invoice->kind->value])
            ->with('issued_invoice', $invoice->id)
            ->with('status', "Transfer out {$invoice->number} is issued: ".fmt_num($invoice->units).' units ('.fmt_rs($invoice->total).') left stock. No ledger was charged.');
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
        abort_unless($invoice->distributor_id === null || $request->user()->canSeeDistributor($invoice->distributor_id), 403);

        return view('billing::print', ['invoice' => $invoice->load(['lines', 'distributor', 'customer', 'issuedBy:id,name', 'creditNoteFor:id,number', 'creditNote:id,number,credit_note_for_id'])]);
    }

    /** The kind the form opens on: Transfer out only for those allowed to make one. */
    private function kindFrom(?string $value, bool $canTransferOut): InvoiceKind
    {
        return $canTransferOut && $value === InvoiceKind::TransferOut->value ? InvoiceKind::TransferOut : InvoiceKind::issuableFrom($value);
    }
}
