<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Ledger\Actions\RecordPayment;
use App\Modules\Ledger\Actions\RemovePayment;
use App\Modules\Ledger\Http\Requests\StorePaymentRequest;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Ledger\Support\StatementRange;
use App\Support\Http\CsvDownload;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LedgerPageController
{
    public function __construct(private readonly LedgerRepository $ledger) {}

    public function index(Request $request): View
    {
        $allowed = $request->user()->visibleDistributorIds();
        $balances = $this->ledger->balances($allowed);
        // Whoever owes the most first, so the list reads as a collection list.
        $list = Account::all($allowed)->sortByDesc(fn (Account $a) => $balances[$a->key()] ?? 0)->values();
        $current = Account::fromKey($request->query('account'), $allowed) ?? $list->first();
        $period = Period::fromRequest($request);
        $year = $this->year($request);
        [$range, $preset] = $this->choice($request);

        return view('ledger::index', [
            'period' => $period,
            'accounts' => $list,
            'balances' => $balances,
            'lastPaid' => $this->ledger->lastPaid(),
            'current' => $current,
            'year' => $year,
            'range' => $range,
            'preset' => $preset,
            'presets' => self::PRESETS,
            'statement' => $current ? $this->ledger->statement($current, $range) : null,
            'canRecord' => $request->user()->can('ledger.record'),
            'canRemove' => $request->user()->can('ledger.remove'),
        ]);
    }

    public function store(StorePaymentRequest $request, RecordPayment $record): RedirectResponse
    {
        $payment = $record->handle($request->account(), $request->payment(), $request->user());

        return back()->with('status', 'Payment of '.fmt_rs($payment->amount)." from {$request->account()->name()} is recorded.");
    }

    public function destroy(Request $request, Payment $payment, RemovePayment $remove): RedirectResponse
    {
        $remove->handle($payment);

        return back()->with('status', 'Payment of '.fmt_rs($payment->amount).' removed from the ledger.');
    }

    public function export(Request $request): StreamedResponse
    {
        $account = Account::fromKey($request->query('account'), $request->user()->visibleDistributorIds()) ?? abort(404);
        $range = $this->range($request);
        $s = $this->ledger->statement($account, $range);

        $drcr = fn (float $v) => $v < 0 ? 'Cr' : 'Dr';
        $rows = array_merge(
            [[$range->from->format('d-m-Y'), '', 'Opening balance', '', '', abs($s['opening']), $drcr($s['opening'])]],
            array_map(fn ($r) => [$r['date']->format('d-m-Y'), $r['type'], trim($r['number'].' / '.$r['detail'], ' /'), $r['debit'] ?: '', $r['credit'] ?: '', abs($r['balance']), $drcr($r['balance'])], $s['rows']),
            [['', '', 'Total', $s['debit'], $s['credit'], abs($s['closing']), $drcr($s['closing'])]],
        );

        return CsvDownload::make(str($account->name())->slug().'-ledger-'.$range->slug().'.csv', ['Date', 'Type', 'Narration', 'Debit', 'Credit', 'Balance', 'Dr/Cr'], $rows);
    }

    public function exportBalances(Request $request): StreamedResponse
    {
        $period = Period::fromRequest($request);
        $rows = array_map(fn ($r) => [$r['account']->name(), $r['account']->sub(), $r['opening'], $r['invoiced'], $r['due'], $r['received'], $r['balance']],
            $this->ledger->month($period, $request->user()->visibleDistributorIds()));

        return CsvDownload::make('balances-'.$period->format('Y-m').'.csv',
            ['Account', 'City / area', 'Opening', 'Invoiced '.$period->format('M Y').' (less returns)', 'Total due', 'Received '.$period->format('M Y'), 'Balance at '.$period->endOfMonth()->format('j M Y')], $rows);
    }

    /** The one Period control on the statement; "Custom" shows the From and To dates. */
    public const PRESETS = ['month' => 'This month', 'last' => 'Last month', 'year' => 'This year', 'custom' => 'Custom'];

    private function range(Request $request): StatementRange
    {
        return $this->choice($request)[0];
    }

    /**
     * The statement's dates and which Period choice they are. Months are relative to the working month,
     * which is also the default; ?year= still opens a whole year (older links), ?from=&to= a custom range.
     *
     * @return array{0: StatementRange, 1: string}
     */
    private function choice(Request $request): array
    {
        $working = Period::fromRequest($request);
        $custom = StatementRange::fromRequest($request);

        return match (true) {
            $custom !== null => [$custom, 'custom'],
            $request->query('range') === 'year' || $request->filled('year') => [StatementRange::year($this->year($request)), 'year'],
            $request->query('range') === 'last' => [StatementRange::month($working->subMonth()), 'last'],
            default => [StatementRange::month($working), 'month'],
        };
    }

    private function year(Request $request): int
    {
        $year = $request->integer('year');

        return $year >= 2020 && $year <= 2100 ? $year : (int) Period::fromRequest($request)->format('Y');
    }
}
