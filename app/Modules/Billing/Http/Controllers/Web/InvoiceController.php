<?php

namespace App\Modules\Billing\Http\Controllers\Web;

use App\Modules\Billing\Actions\CancelInvoice;
use App\Modules\Billing\Actions\CorrectInvoice;
use App\Modules\Billing\Actions\InvoicePrintDetails;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\IssueTransferOut;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Http\Requests\CancelInvoiceRequest;
use App\Modules\Billing\Http\Requests\IssueInvoiceRequest;
use App\Modules\Billing\Http\Requests\TransferOutRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Ledger\Repositories\AccountDirectory;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Repositories\StockBatches;
use App\Support\Http\PdfDocument;
use App\Support\Period;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController
{
    public function __construct(private readonly InvoiceRepository $invoices, private readonly ProductRepRepository $assignments) {}

    /** The new-invoice form, and the month's invoices, return invoices and credit notes. */
    public function index(Request $request, ProductRepository $products, MedicalRepRepository $reps, LedgerRepository $ledger, StockBatches $batches, AccountDirectory $directory): View
    {
        $period = Period::fromRequest($request);
        $allowed = $request->user()->visibleDistributorIds();
        $accounts = Account::all($allowed);
        $filter = Account::fromKey($request->query('account'), $allowed);

        $correcting = null;
        if ($id = $request->integer('correct')) {
            try {
                $correcting = $this->invoices->forCorrection($id, $request->user())->load('lines');
            } catch (DomainException $e) {
                abort(422, $e->getMessage());
            }
        }

        $search = mb_substr(trim((string) $request->string('search')), 0, 100);
        $balances = $request->user()->can('ledger.view') ? collect($ledger->month($period, $allowed))
            ->filter(fn ($row) => ! $filter || $row['account']->key() === $filter->key()) : null;

        return view('billing::index', [
            'search' => $search,
            'balances' => $balances,
            // Today's balance beside "Bill to", for people who may see the ledger.
            'accountBalances' => $request->user()->can('ledger.view') ? $directory->balances($allowed) : null,
            'period' => $period,
            'accounts' => $accounts,
            'filter' => $filter,
            'kind' => $this->kindFrom($request->query('kind'), $request->user()->can('invoices.transfer_out')),
            'products' => $products->withCurrentRate()->where('is_active', true)->values(),
            'batches' => $batches->inStock(),
            'month' => $this->invoices->forMonth($period, $allowed, account: $filter, search: $search),
            'issued' => ($id = session('issued_invoice')) ? Invoice::with(['lines', 'distributor', 'customer'])->when($allowed !== null, fn ($query) => $query->whereIn('distributor_id', $allowed))->find($id) : null,
            'canAddDirect' => $request->user()->can('customers.view') && $request->user()->can('customers.add')
                && ($allowed === null || $request->user()->canSeeDistributor(Distributor::direct()->id)),
            'reps' => $reps->active(),
            // A direct customer's own rep, picked for them on the form.
            'customerReps' => $reps->repOfCustomers($accounts->filter->isDirectCustomer()->map(fn ($a) => $a->customer->id)->values()->all()),
            'lastReps' => $this->invoices->lastRepByDistributor($allowed),
            // "Duplicate" on an invoice in the list starts a new one with its bill-to, rep and lines (M2).
            'correcting' => $correcting,
            'duplicate' => $correcting ?? (($dup = $request->integer('duplicate')) ? Invoice::with('lines')->where('kind', 'invoice')
                ->when($allowed !== null, fn ($q) => $q->whereIn('distributor_id', $allowed))->find($dup) : null),
            'canIssue' => $request->user()->can('invoices.issue'),
            'canTransferOut' => $request->user()->can('invoices.transfer_out'),
            'canCancel' => $request->user()->can('invoices.cancel'),
        ]);
    }

    /** Background requests can only price a draft, even if the client sends action=issue. */
    public function preview(IssueInvoiceRequest $request): JsonResponse
    {
        return $this->previewResponse($request);
    }

    public function previewTransferOut(TransferOutRequest $request): JsonResponse
    {
        return $this->previewResponse($request);
    }

    private function previewResponse(IssueInvoiceRequest|TransferOutRequest $request): JsonResponse
    {
        try {
            $preview = $this->quote($request);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Render the same figures and visibility rules as the full-page preview.
        return response()->json([
            'history' => $preview['history'],
            'summary' => view('billing::_summary', compact('preview'))->render(),
            'breakdown' => view('billing::_lines', ['precision' => 2] + $preview)->render(),
        ]);
    }

    private function quote(IssueInvoiceRequest|TransferOutRequest $request): array
    {
        $history = [];
        $discountPercent = 0;
        $original = null;
        if ($request instanceof TransferOutRequest) {
            $date = $request->transferDate();
            $kind = InvoiceKind::TransferOut;
            $lines = $this->invoices->priceTransferOut($request->lines(), $date);
            $to = 'Stock transfer out';
        } else {
            $date = $request->invoiceDate();
            $kind = $request->kind();
            $details = $request->details();
            $discountPercent = $details['discount_percent'];
            $lines = $this->invoices->price($request->lines(), $date, $kind, $discountPercent);
            $account = $request->account();
            $to = $account->name();
            if ($id = $request->integer('corrects')) {
                $original = $this->invoices->forCorrection($id, $request->user());
                if ($original->account() !== $account->key() || ! $original->issued_on->isSameDay($date)) {
                    throw new DomainException('Keep the original invoice date and account.');
                }
            }
            $history = $this->invoices->previousSales($account, $date, array_column($lines, 'product_id'), $original?->id);
            [, $lines] = $this->assignments->invoice($account, $date, $lines, $details);
            $names = $this->assignments->names($lines);
            foreach ($lines as $key => $line) {
                $lines[$key]['rep_name'] = $names[$line['credited_rep_id']] ?? 'No medical rep';
            }
        }

        return [
            'original' => $original?->only(['number', 'total']),
            'discount_percent' => $discountPercent,
            'history' => $history,
            'lines' => $lines,
            'totals' => $this->invoices->totals($lines),
            'to' => $to,
            'kind' => $kind->value,
            'date' => $date->format('j M Y'),
            'hasRep' => ! empty(array_filter(array_column($lines, 'credited_rep_id'))),
            'incentive' => round(collect($lines)->whereNotNull('credited_rep_id')->sum('incentive'), 2),
        ];
    }

    /** Normal form submissions also support a preview if background pricing is unavailable. */
    public function store(IssueInvoiceRequest $request, IssueInvoice $issue, CorrectInvoice $correct): RedirectResponse
    {
        try {
            if ($request->previewing()) {
                return back()->withInput()->with('invoice_preview', $this->quote($request));
            }

            $account = $request->account();
            $invoice = $request->filled('corrects')
                ? $correct->handle($request->integer('corrects'), $request->validated('correction_reason'), $account, $request->invoiceDate(), $request->lines(), $request->details(), $request->user())
                : $issue->handle($account, $request->invoiceDate(), $request->kind(), $request->lines(), $request->user(), $request->details());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('invoices.index', ['period' => $invoice->period->format('Y-m'), 'kind' => $invoice->kind->value])
            ->with('issued_invoice', $invoice->id)
            ->with('status', "{$invoice->kind->label()} {$invoice->number} is issued to {$account->name()}: ".fmt_rs($invoice->total, 2).'. Stock and the ledger are updated.');
    }

    /** A transfer out: "Check figures" prices it without saving; "Issue" saves it and takes the stock out. */
    public function storeTransferOut(TransferOutRequest $request, IssueTransferOut $issue): RedirectResponse
    {
        try {
            if ($request->previewing()) {
                return back()->withInput()->with('invoice_preview', $this->quote($request));
            }

            $invoice = $issue->handle($request->transferDate(), $request->lines(), $request->comment(), $request->user(), $request->validated('reference'));
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('invoices.index', ['period' => $invoice->period->format('Y-m'), 'kind' => $invoice->kind->value])
            ->with('issued_invoice', $invoice->id)
            ->with('status', "Transfer out {$invoice->number} is issued: ".fmt_num($invoice->units).' units ('.fmt_rs($invoice->total, 2).') left stock. No ledger was charged.');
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
    public function print(Request $request, Invoice $invoice): View|StreamedResponse
    {
        abort_unless($invoice->distributor_id === null || $request->user()->canSeeDistributor($invoice->distributor_id), 403);

        $invoice->load([
            'customer', 'distributor', 'replaces:id,number', 'replacement:id,replaces_id,number',
            'lines.creditedRep:id,name', 'medicalRep:id,name', 'issuedBy:id,name',
            'creditNoteFor:id,number', 'creditNote:id,number,credit_note_for_id',
        ]);

        $data = ['invoice' => $invoice] + InvoicePrintDetails::forPrint($invoice);

        return $request->query('format') === 'pdf'
            ? PdfDocument::render('billing::print', $data, $invoice->number)
            : view('billing::print', $data);
    }

    /** The kind the form opens on: Transfer out only for those allowed to make one. */
    private function kindFrom(?string $value, bool $canTransferOut): InvoiceKind
    {
        return $canTransferOut && $value === InvoiceKind::TransferOut->value ? InvoiceKind::TransferOut : InvoiceKind::issuableFrom($value);
    }
}
