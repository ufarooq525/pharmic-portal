<?php

namespace App\Modules\Billing\Http\Controllers\Web;

use App\Modules\Billing\Actions\InvoicePrintDetails;
use App\Modules\Billing\Actions\SaveDummyInvoice;
use App\Modules\Billing\Http\Requests\DummyInvoiceRequest;
use App\Modules\Billing\Models\DummyInvoice;
use App\Modules\Billing\Repositories\DummyInvoiceRepository;
use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Ledger\Support\Account;
use App\Support\Period;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DummyInvoiceController
{
    public function __construct(private readonly DummyInvoiceRepository $documents) {}

    public function index(Request $request, ProductRepository $products): View
    {
        $period = Period::fromRequest($request);
        $allowed = $request->user()->visibleDistributorIds();
        $search = mb_substr(trim((string) $request->string('search')), 0, 100);
        $canIssue = $request->user()->can('invoices.issue');

        return view('billing::dummy', [
            'period' => $period, 'search' => $search, 'canIssue' => $canIssue,
            'documents' => $this->documents->forMonth($period, $allowed, $search),
            'accounts' => $canIssue ? Account::all($allowed) : collect(),
            'products' => $canIssue ? $products->withCurrentRate()->where('is_active', true)->values() : collect(),
        ]);
    }

    private function quote(DummyInvoiceRequest $request): array
    {
        $date = $request->invoiceDate();

        return $this->documents->quote($request->lines(), $date, $request->details()['discount_percent']) + [
            'dummy' => true, 'to' => $request->account()->name(), 'date' => $date->format('j M Y'),
            'kind' => 'invoice', 'history' => [],
        ];
    }

    public function preview(DummyInvoiceRequest $request): JsonResponse
    {
        try {
            $preview = $this->quote($request);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'history' => [],
            'summary' => view('billing::_summary', compact('preview'))->render(),
            'breakdown' => view('billing::_lines', ['precision' => 2] + $preview)->render(),
        ]);
    }

    public function store(DummyInvoiceRequest $request, SaveDummyInvoice $save): RedirectResponse
    {
        try {
            if ($request->previewing()) {
                return back()->withInput()->with('dummy_preview', $this->quote($request));
            }
            $document = $save->handle($request->account(), $request->invoiceDate(), $request->lines(), $request->details(), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('invoices.dummy.index', ['period' => $document->issued_on->format('Y-m'), 'saved' => $document->number])
            ->with('saved_dummy', $document->number);
    }

    public function print(Request $request, DummyInvoice $document): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($request->user()->canSeeDistributor($document->distributor_id), 403);

        $data = [
            'invoice' => $document, 'dummy' => true,
            'printedLines' => collect($document->items)->map(fn ($item) => (object) $item),
            'amounts' => (object) $document->print_snapshot['totals'],
        ] + InvoicePrintDetails::fromSnapshot($document->print_snapshot);

        return $request->query('format') === 'pdf'
            ? \App\Support\Http\PdfDocument::render('billing::print', $data, $document->number)
            : view('billing::print', $data);
    }
}
