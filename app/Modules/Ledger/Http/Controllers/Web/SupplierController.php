<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Ledger\Actions\CreateSupplier;
use App\Modules\Ledger\Actions\EditSupplierPayment;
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
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController
{
    public function index(SupplierEntryRequest $request, SupplierLedger $ledger, LedgerRepository $accounts, ?SupplierAccount $supplier = null): View|StreamedResponse|RedirectResponse
    {
        [$period, $from, $to] = $this->dates($request);
        // Keep the selected account in the path, including after a refresh.
        if (! $supplier && $request->filled('statement')) {
            $dates = ['period' => $period->format('Y-m'), 'from' => $from, 'to' => $to];
            if ($request->query('statement') === 'all') {
                return to_route('suppliers.all', $dates);
            }

            $id = $request->query('statement');
            abort_unless(is_string($id) && ctype_digit($id), 404);

            return to_route('suppliers.index', [$id] + $dates);
        }

        $suppliers = SupplierAccount::orderBy('name')->get();
        $supplier ??= $suppliers->first();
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

        return view('ledger::suppliers', compact('period', 'supplier', 'suppliers', 'from', 'to') + ['all' => false]
            + $this->overall($ledger, $accounts, $suppliers, $to) + $data);
    }

    /** Every supplier's statement on one page for the same dates, with a line per supplier. */
    public function all(SupplierEntryRequest $request, SupplierLedger $ledger, LedgerRepository $accounts): View|StreamedResponse
    {
        [$period, $from, $to] = $this->dates($request);
        $suppliers = SupplierAccount::orderBy('name')->get();
        $data = $ledger->combined($suppliers, $from, $to);
        if ($request->boolean('export')) {
            $rows = [
                ...array_map(fn ($line) => [$line['supplier']->name, 'Summary', 'Opening '.$line['opening'], '', '', '', $line['debit'], $line['credit'], $line['closing'], ''], $data['summary']),
                ...$data['rows'],
                ['All suppliers', 'Total', 'Opening '.$data['opening'], '', '', '', $data['debit'], $data['credit'], $data['closing'], ''],
            ];

            return CsvDownload::make("suppliers-all-{$from}-{$to}.csv", $data['headings'], $rows,
                'All suppliers · Supplier ledger · '.$from.' to '.$to.' · Advances in brackets');
        }

        return view('ledger::suppliers', compact('period', 'suppliers', 'from', 'to') + ['supplier' => null, 'all' => true]
            + $this->overall($ledger, $accounts, $suppliers, $to) + $data);
    }

    /** @return array{0: CarbonImmutable, 1: string, 2: string} the working month and the From / To dates */
    private function dates(SupplierEntryRequest $request): array
    {
        $period = Period::fromRequest($request);
        $from = $request->validated('from') ?? $period->startOfMonth()->toDateString();
        $to = $request->validated('to') ?? $period->endOfMonth()->toDateString();
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'Choose an end date on or after the start date.']);
        }

        return [$period, $from, $to];
    }

    /** All suppliers at the end date, beside what customers and distributors owe us on the same date. */
    private function overall(SupplierLedger $ledger, LedgerRepository $accounts, Collection $suppliers, string $to): array
    {
        $balances = $ledger->balances($suppliers, $to);
        $end = CarbonImmutable::parse($to);
        $market = collect($accounts->month($end->startOfMonth(), null, $end))->where('balance', '>', 0)->sum('balance');

        return ['balances' => $balances, 'overall' => [
            'owed' => SupplierLedger::money(array_sum(array_filter($balances, fn ($b) => $b > 0))),
            'advance' => SupplierLedger::money(-array_sum(array_filter($balances, fn ($b) => $b < 0))),
            'market' => number_format($market, 2),
        ]];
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

    public function updatePayment(SupplierEntryRequest $request, SupplierAccount $supplier, int $payment, EditSupplierPayment $action): RedirectResponse
    {
        $action->update($supplier, $payment, $request->validated());

        return back()->with('status', 'Supplier payment corrected. The activity log keeps what it was.');
    }

    public function removePayment(SupplierAccount $supplier, int $payment, EditSupplierPayment $action): RedirectResponse
    {
        $action->remove($supplier, $payment);

        return back()->with('status', 'Supplier payment removed. The activity log keeps what it was.');
    }

    public function link(SupplierEntryRequest $request, StockReceipt $receipt, LinkSupplierReceipt $action): RedirectResponse
    {
        $action->handle($receipt, $request->integer('supplier_account_id'));

        return back()->with('status', 'Receipt linked. Stock quantities stayed the same.');
    }
}
