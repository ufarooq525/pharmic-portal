<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Ledger\Actions\CreateSupplier;
use App\Modules\Ledger\Actions\LinkSupplierReceipt;
use App\Modules\Ledger\Actions\PaySupplier;
use App\Modules\Ledger\Http\Requests\SupplierEntryRequest;
use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Repositories\SupplierLedger;
use App\Modules\Sales\Models\StockReceipt;
use App\Support\Http\CsvDownload;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController
{
    public function index(SupplierEntryRequest $request, SupplierLedger $ledger, LedgerRepository $accounts, ?SupplierAccount $supplier = null): View|StreamedResponse
    {
        $period = Period::fromRequest($request);
        $suppliers = SupplierAccount::orderBy('name')->get();
        $supplier ??= $suppliers->first();
        $from = $request->validated('from') ?? $period->startOfMonth()->toDateString();
        $to = $request->validated('to') ?? $period->endOfMonth()->toDateString();
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'Choose an end date on or after the start date.']);
        }
        $data = $supplier ? $ledger->statement($supplier, $from, $to) : [];
        if ($supplier && $request->boolean('export')) {
            $rows = [
                ['', 'Opening balance', '', '', '', '', '', $data['opening'], ''],
                ...$data['rows'],
                ['', 'Total', '', '', '', $data['debit'], $data['credit'], $data['closing'], ''],
            ];

            return CsvDownload::make("supplier-{$supplier->id}-{$from}-{$to}.csv", $data['headings'], $rows,
                $supplier->name.' · Supplier ledger · '.$from.' to '.$to.' · Advances in brackets');
        }

        // All suppliers at the end date, beside what customers and distributors owe us on the same date.
        $balances = $ledger->balances($suppliers, $to);
        $end = CarbonImmutable::parse($to);
        $market = collect($accounts->month($end->startOfMonth(), null, $end))->where('balance', '>', 0)->sum('balance');
        $overall = [
            'owed' => SupplierLedger::money(array_sum(array_filter($balances, fn ($b) => $b > 0))),
            'advance' => SupplierLedger::money(-array_sum(array_filter($balances, fn ($b) => $b < 0))),
            'market' => number_format($market, 2),
        ];

        return view('ledger::suppliers', compact('period', 'supplier', 'suppliers', 'from', 'to', 'balances', 'overall') + $data);
    }

    public function store(SupplierEntryRequest $request, CreateSupplier $action): RedirectResponse
    {
        $supplier = $action->handle($request->validated());

        return to_route('suppliers.index', [$supplier, 'period' => $supplier->opening_on?->format('Y-m') ?? Period::fromRequest($request)->format('Y-m')])->with('status', 'Supplier added.');
    }

    public function pay(SupplierEntryRequest $request, SupplierAccount $supplier, PaySupplier $action): RedirectResponse
    {
        $action->handle($supplier, $request->validated());

        return to_route('suppliers.index', [$supplier, 'period' => substr($request->validated('paid_on'), 0, 7)])->with('status', 'Supplier payment recorded.');
    }

    public function link(SupplierEntryRequest $request, StockReceipt $receipt, LinkSupplierReceipt $action): RedirectResponse
    {
        $action->handle($receipt, $request->integer('supplier_account_id'));

        return back()->with('status','Receipt linked. Stock quantities stayed the same.');
    }
}
