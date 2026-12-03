<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Ledger\Actions\RecordPayment;
use App\Modules\Ledger\Actions\RemovePayment;
use App\Modules\Ledger\Http\Requests\StorePaymentRequest;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Support\Http\CsvDownload;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Distributor ledgers: confirmed monthly invoices (debit) against payments received (credit). */
class LedgerPageController
{
    public function __construct(private readonly LedgerRepository $ledger) {}

    public function index(Request $request, DistributorRepository $distributors): View
    {
        $allowed = $request->user()->visibleDistributorIds();
        $balances = $this->ledger->balances();
        // Whoever owes the most first, so the list reads as a collection list.
        $list = $distributors->visible($allowed)->sortByDesc(fn ($d) => $balances[$d->id] ?? 0)->values();
        $current = $list->firstWhere('id', $request->integer('distributor')) ?? $list->first();
        $period = Period::fromRequest($request);
        $year = $this->year($request);

        return view('ledger::index', [
            'period' => $period,
            'month' => $this->ledger->month($period, $allowed),
            'distributors' => $list,
            'balances' => $balances,
            'lastPaid' => Payment::whereIn('distributor_id', $list->pluck('id'))->groupBy('distributor_id')->selectRaw('distributor_id, MAX(paid_on) as paid_on')->pluck('paid_on', 'distributor_id'),
            'current' => $current,
            'year' => $year,
            'statement' => $current ? $this->ledger->statement($current, $year) : null,
            'canRecord' => $request->user()->can('ledger.record'),
            'canRemove' => $request->user()->can('ledger.remove'),
        ]);
    }

    public function store(StorePaymentRequest $request, Distributor $distributor, RecordPayment $record): RedirectResponse
    {
        $payment = $record->handle($distributor, $request->validated(), $request->user());

        return back()->with('status', 'Payment of '.fmt_rs($payment->amount)." from {$distributor->name} is recorded.");
    }

    public function destroy(Payment $payment, RemovePayment $remove): RedirectResponse
    {
        $remove->handle($payment);

        return back()->with('status', 'Payment of '.fmt_rs($payment->amount).' removed from the ledger.');
    }

    public function export(Request $request, Distributor $distributor): StreamedResponse
    {
        abort_unless($request->user()->canSeeDistributor($distributor->id), 403);
        $year = $this->year($request);
        $s = $this->ledger->statement($distributor, $year);

        $rows = array_merge(
            [['', 'Opening balance', '', '', '', $s['opening']]],
            array_map(fn ($r) => [$r['date']->format('Y-m-d'), $r['what'], $r['detail'], $r['debit'] ?: '', $r['credit'] ?: '', $r['balance']], $s['rows']),
            [['', 'Closing balance', '', $s['debit'], $s['credit'], $s['closing']]],
        );

        return CsvDownload::make(str($distributor->name)->slug()."-ledger-{$year}.csv", ['Date', 'Entry', 'Detail', 'Debit (invoices)', 'Credit (payments)', 'Balance'], $rows);
    }

    /** Month-end summary for the accountant: every distributor's opening, invoiced, received and balance for the month. */
    public function exportBalances(Request $request): StreamedResponse
    {
        $period = Period::fromRequest($request);
        $rows = array_map(fn ($r) => [$r['distributor']->name, $r['distributor']->city, $r['opening'], $r['invoiced'], $r['due'], $r['received'], $r['balance'], $r['status']?->label() ?? 'File not received'],
            $this->ledger->month($period, $request->user()->visibleDistributorIds()));

        return CsvDownload::make('balances-'.$period->format('Y-m').'.csv',
            ['Distributor', 'City', 'Opening', 'Invoiced '.$period->format('M Y'), 'Total due', 'Received '.$period->format('M Y'), 'Balance at '.$period->endOfMonth()->format('j M Y'), $period->format('F').' file'], $rows);
    }

    private function year(Request $request): int
    {
        $year = $request->integer('year');

        return $year >= 2020 && $year <= 2100 ? $year : (int) Period::fromRequest($request)->format('Y');
    }
}
