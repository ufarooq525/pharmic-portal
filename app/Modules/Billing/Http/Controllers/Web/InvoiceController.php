<?php

namespace App\Modules\Billing\Http\Controllers\Web;

use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Http\Requests\CancelInvoiceRequest;
use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Distribution\Repositories\CustomerRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Support\Period;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly DistributorRepository $distributors,
        private readonly CustomerRepository $customers,
    ) {}

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $allowed = $request->user()->visibleDistributorIds();
        $distributors = $this->distributors->visible($allowed);
        [$distributor, $customer] = $this->invoices->resolveBillTo((string) $request->query('to'), $distributors);
        if ($customer && $request->filled('of') && $customer->distributor_id !== $request->integer('of')) {
            [$distributor, $customer] = [null, null];   // another distributor was just picked: choose its customer next
        }
        $kind = InvoiceKind::issuableFrom($request->query('kind'));
        // Who to bill: a distributor's whole account, or one customer (picked after choosing its distributor).
        $bill = $customer || $request->query('bill') === 'customer' ? 'customer' : 'distributor';
        $of = $customer ? $distributor : $distributors->firstWhere('id', $request->integer('of'));
        $issued = $distributor ? $this->invoices->issuedFor($distributor, $customer, $period, $kind)?->load(['issuedBy:id,name', 'creditNote']) : null;
        $lines = $issued ? $issued->lines->map->toArray()->all() : ($distributor ? $this->invoices->lines($distributor, $customer, $period, $kind) : []);

        return view('billing::index', [
            'period' => $period,
            'distributors' => $distributors,
            'customers' => $this->customers->boughtIn($period, $distributors->pluck('id')->all())->groupBy('distributor_id'),
            'to' => (string) $request->query('to'),
            'kind' => $kind,
            'bill' => $bill,
            'of' => $of,
            'covered' => $distributor && ! $issued ? $this->invoices->overlapping($distributor, $customer, $period, $kind) : null,
            'distributor' => $distributor,
            'customer' => $customer,
            'issued' => $issued,
            'lines' => $lines,
            'totals' => $issued ? $issued->only(['units', 'bonus', 'value', 'sales_tax', 'withholding_tax', 'total']) : $this->invoices->totals($lines),
            'month' => $this->invoices->forMonth($period, $allowed),
            'canIssue' => $request->user()->can('invoices.issue'),
            'canCancel' => $request->user()->can('invoices.cancel'),
        ]);
    }

    public function store(IssueInvoiceRequest $request, IssueInvoice $issue): RedirectResponse
    {
        [$distributor, $customer] = $request->billTo();

        try {
            $invoice = $issue->handle($distributor, $customer, $request->period(), $request->user(), $request->kind());
        } catch (DomainException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return back()->with('status', "{$invoice->kind->label()} {$invoice->number} is issued and locked. Corrections now go through a credit note.");
    }

    public function cancel(CancelInvoiceRequest $request, Invoice $invoice, CancelInvoice $cancel): RedirectResponse
    {
        try {
            $note = $cancel->handle($invoice, $request->validated('reason'), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return back()->with('status', "{$invoice->number} is cancelled. Credit note {$note->number} reverses it; you can now issue a new ".mb_strtolower($invoice->kind->label()).'.');
    }

    /** A clean page to print or save as PDF. */
    public function print(Request $request, Invoice $invoice): View
    {
        abort_unless($request->user()->canSeeDistributor($invoice->distributor_id), 403);

        return view('billing::print', ['invoice' => $invoice->load(['lines', 'distributor', 'customer', 'issuedBy:id,name', 'creditNoteFor:id,number'])]);
    }
}
