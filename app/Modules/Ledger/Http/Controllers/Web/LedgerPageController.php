<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Models\User;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Ledger\Actions\ApplyReceipt;
use App\Modules\Ledger\Actions\RecordPayment;
use App\Modules\Ledger\Actions\RemovePayment;
use App\Modules\Ledger\Actions\UpdateLedgerProfile;
use App\Modules\Ledger\Http\Requests\LedgerRequest;
use App\Modules\Ledger\Http\Requests\MatchReceiptRequest;
use App\Modules\Ledger\Http\Requests\StorePaymentRequest;
use App\Modules\Ledger\Http\Requests\UpdateLedgerProfileRequest;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\AccountDirectory;
use App\Modules\Ledger\Repositories\AllocationRepository;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Ledger\Support\StatementRange;
use App\Support\Http\CsvDownload;
use App\Support\Period;
use App\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LedgerPageController
{
    public function __construct(private readonly LedgerRepository $ledger, private readonly AllocationRepository $allocations) {}

    public function index(LedgerRequest $request, AccountDirectory $directory, MedicalRepRepository $medicalReps): View
    {
        $allowed = $request->user()->visibleDistributorIds();
        $period = Period::fromRequest($request);
        $canRecord = $request->user()->can('ledger.record');
        $current = Account::fromKey($request->query('account'), $allowed);
        if (! $current) {
            if ($request->filled('account')) {
                abort_unless($directory->isDirectGroup($request->query('account'), $allowed), 404);
                $request->query->remove('account');
                $request->query->set('type', 'customer');
            }
            $accounts = $directory->page($allowed, ['type' => $request->query('type')] + $request->validated(), PerPage::resolve('page', 25));
            $summary = $directory->summary($allowed, $request->query('type'), $request->validated('area'));
            $areas = $directory->areas($allowed, $request->query('type'));

            $directId = $directory->visibleDirectId($allowed);
            // Choosing a rep opens their ledger: the direct statement for that rep, with their sales.
            $reps = $directId ? $medicalReps->active()->pluck('name', 'id') : collect();

            // Rep and salesman columns, except on the Distributors tab.
            $people = $request->query('type') === 'distributor' ? null
                : $directory->people($accounts->getCollection()->pluck('client_id')->filter()->map(fn ($id) => (int) $id)->values()->all());

            return view('ledger::accounts', compact('directId', 'period', 'accounts', 'summary', 'canRecord', 'reps', 'areas', 'people'));
        }
        [$range, $preset] = $this->choice($request, $current);
        $entry = $request->validated('entry');

        $today = today()->toDateString();
        $through = $range->to->toDateString();
        $bills = $this->allocations->invoices($current, $through);
        $receipts = $this->allocations->receipts($current, $through);
        $open = $canRecord ? ($through === $today ? $bills : $this->allocations->invoices($current, $today))->where('due', '>', 0) : collect();
        $unmatched = $canRecord ? ($through === $today ? $receipts : $this->allocations->receipts($current, $today))->where('free', '>', 0) : collect();
        $matching = $canRecord ? $request->integer('match') : null;

        return view('ledger::index', compact('bills', 'receipts', 'open', 'unmatched', 'matching') + compact('period', 'current', 'range', 'preset', 'canRecord', 'entry') + [
            'presets' => self::PRESETS,
            'types' => LedgerRepository::TYPES,
            'collectors' => $canRecord ? User::where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'statement' => $this->ledger->history($current, $range, $entry),
            'due' => $this->ledger->currentBalance($current),
            'canRemove' => $request->user()->can('ledger.remove'),
        ]);
    }

    public function updateProfile(UpdateLedgerProfileRequest $request, UpdateLedgerProfile $update): RedirectResponse
    {
        $update->handle($request->account(), $request->categories(), $request->has('active') ? $request->boolean('active') : null);

        return back()->with('status', 'Account details updated.');
    }

    public function store(StorePaymentRequest $request, RecordPayment $record): RedirectResponse
    {
        $payment = $record->handle($request->account(), $request->payment(), $request->user(), $request->safe()->only(['allocation', 'matches']));

        return back()->with('status', $payment->type->label().' of '.fmt_rs($payment->amount, 2).' recorded for '.$request->account()->name().'.');
    }

    public function matchReceipt(MatchReceiptRequest $request, int $payment, ApplyReceipt $apply): RedirectResponse
    {
        $amount = $apply->handle($request->account(), $payment, $request->validated(), $request->user());

        return back()->with('status', fmt_rs($amount / 100, 2).' matched. Account balance unchanged.');
    }

    public function destroy(Request $request, Payment $payment, RemovePayment $remove): RedirectResponse
    {
        abort_unless($request->user()->canSeeDistributor($payment->distributor_id), 404);
        $remove->handle($payment);

        return back()->with('status', 'Payment of '.fmt_rs($payment->amount).' removed from the ledger.');
    }

    public function export(LedgerRequest $request): StreamedResponse
    {
        $account = Account::fromKey($request->query('account'), $request->user()->visibleDistributorIds()) ?? abort(404);
        [$range] = $this->choice($request, $account);
        $entry = $request->validated('entry');
        $s = $this->ledger->history($account, $range, $entry);

        $drcr = fn (float $v) => $v < 0 ? 'Cr' : 'Dr';
        $rows = array_merge(
            [[$range->from->format('d-m-Y'), '', 'Opening balance', '', '', abs($s['opening']), $drcr($s['opening']), '']],
            array_map(fn ($r) => [$r['date']->format('d-m-Y'), $r['type'], trim($r['number'].' / '.$r['detail'], ' /'), $r['debit'] ?: '', $r['credit'] ?: '', abs($r['balance']), $drcr($r['balance']), fmt_timestamp($r['created_at'])], $s['rows']),
            [['', '', $entry ? 'Full period total (all types)' : 'Total', $s['debit'], $s['credit'], abs($s['closing']), $drcr($s['closing']), '']],
        );

        return CsvDownload::make(str($account->name())->slug().'-ledger-'.$range->slug().'.csv', ['Date', 'Type', 'Narration', 'Debit', 'Credit', 'Balance', 'Dr/Cr', 'Created'], $rows, $account->name().' · Statement · '.$range->label().($entry ? ' · '.$entry : ''));
    }

    public function exportBalances(Request $request): StreamedResponse
    {
        $period = Period::fromRequest($request);
        $type = $request->validate(['type' => ['nullable', 'in:customer,distributor']])['type'] ?? null;
        $accounts = $this->ledger->month($period, $request->user()->visibleDistributorIds());
        if ($type) {
            $accounts = array_filter($accounts, fn ($r) => $r['account']->isDirectCustomer() === ($type === 'customer'));
        }
        $rows = array_map(fn ($r) => [$r['account']->name(), $r['account']->sub(), $r['opening'], $r['invoiced'], $r['due'], $r['received'], $r['balance'], fmt_timestamp(($r['account']->customer ?? $r['account']->distributor)->created_at)],
            $accounts);

        return CsvDownload::make(($type ? $type.'-' : '').'balances-'.$period->format('Y-m').'.csv',
            ['Account', 'City / area', 'Opening', 'Invoiced '.$period->format('M Y').' (less returns)', 'Total due', 'Received '.$period->format('M Y'), 'Balance at '.$period->endOfMonth()->format('j M Y'), 'Account created'], $rows);
    }

    /** The one Period control on the statement; "Custom" shows the From and To dates. */
    public const PRESETS = ['month' => 'This month', 'last' => 'Last month', 'year' => 'This year', 'all' => 'All history', 'custom' => 'Custom'];

    /**
     * The statement's dates and which Period choice they are. Months are relative to the working month,
     * which is also the default; ?year= still opens a whole year (older links), ?from=&to= a custom range.
     *
     * @return array{0: StatementRange, 1: string}
     */
    private function choice(Request $request, Account $account): array
    {
        $working = Period::fromRequest($request);
        $custom = StatementRange::fromRequest($request);

        return match (true) {
            $request->query('range') === 'all' => [$this->ledger->fullRange($account), 'all'],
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
