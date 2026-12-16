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
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Support\Account;
use App\Support\Period;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController
{
    public function __construct(private readonly InvoiceRepository $invoices) {}

    /** The new-invoice form, and the month's invoices, return invoices and credit notes. */
    public function index(Request $request, ProductRepository $products, LedgerRepository $ledger): View
    {
        $period = Period::fromRequest($request);
        $allowed = $request->user()->visibleDistributorIds();
        $accounts = Account::all($allowed);
        $filter = Account::fromKey($request->query('account'), $allowed);

        $search = mb_substr(trim((string) $request->string('search')), 0, 100);
        $balances = $request->user()->can('ledger.view') ? collect($ledger->month($period, $allowed))
            ->filter(fn ($row) => ! $filter || $row['account']->key() === $filter->key()) : null;

        return view('billing::index', [
            'search' => $search,
            'balances' => $balances,
            'period' => $period,
            'accounts' => $accounts,
            'filter' => $filter,
            'kind' => InvoiceKind::issuableFrom($request->query('kind')),
            'products' => $products->withCurrentRate()->where('is_active', true)->values(),
            'month' => $this->invoices->forMonth($period, $allowed, account: $filter, search: $search),
            'issued' => ($id = session('issued_invoice')) ? Invoice::with(['lines', 'distributor', 'customer'])->when($allowed !== null, fn ($query) => $query->whereIn('distributor_id', $allowed))->find($id) : null,
            'canAddDirect' => $request->user()->can('customers.view') && $request->user()->can('customers.add')
                && ($allowed === null || $request->user()->canSeeDistributor(Distributor::direct()->id)),
            'canIssue' => $request->user()->can('invoices.issue'),
            'canCancel' => $request->user()->can('invoices.cancel'),
        ]);
    }

    /** Background requests can only price a draft, even if the client sends action=issue. */
    public function preview(IssueInvoiceRequest $request): JsonResponse
    {
        try {
            $preview = $this->quote($request);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Send only the amounts visible on a bill, never the internal costs or incentives.
        return response()->json([
            'summary' => view('billing::_summary', compact('preview'))->render(),
            'breakdown' => view('billing::_lines', $preview)->render(),
        ]);
    }

    private function quote(IssueInvoiceRequest $request): array
    {
        $lines = $this->invoices->price($request->lines(), $request->invoiceDate(), $request->kind());

        return [
            'lines' => $lines,
            'totals' => $this->invoices->totals($lines),
            'to' => $request->account()->name(),
            'kind' => $request->kind()->value,
            'date' => $request->invoiceDate()->format('j M Y'),
        ];
    }

    /** Normal form submissions also support a preview if background pricing is unavailable. */
    public function store(IssueInvoiceRequest $request, IssueInvoice $issue): RedirectResponse
    {
        try {
            if ($request->previewing()) {
                return back()->withInput()->with('invoice_preview', $this->quote($request));
            }

            $account = $request->account();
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
