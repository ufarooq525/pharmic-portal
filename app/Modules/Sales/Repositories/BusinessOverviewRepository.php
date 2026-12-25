<?php

namespace App\Modules\Sales\Repositories;

use App\Models\User;
use App\Modules\Ledger\Enums\PaymentType;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Support\ReportRange;

/** Period activity and closing positions use the same cutoff. Monthly tasks stay independent. */
class BusinessOverviewRepository
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly RepPerformanceRepository $performance,
        private readonly LedgerRepository $ledger,
        private readonly DashboardRepository $dashboard,
        private readonly PayrollRepository $payroll,
        private readonly SalesTotal $sales,
    ) {}

    public function for(ReportRange $range, User $user): array
    {
        $scope = $user->visibleDistributorIds();
        $period = $range->to->startOfMonth();
        $profit = $this->reports->build(ReportType::Profit, $range, ['scope' => $scope, 'group' => 'month']);
        $reps = $this->performance->report($range, $scope, null, personal: false, ledger: false, preview: false, wholeFiles: true);
        $balances = collect($this->ledger->month($period, $scope, $range->to));
        $debtors = $balances->where('balance', '>', 0)->sortByDesc('balance');
        $stock = $this->dashboard->stockAt($range->to);
        $details = $user->can('ledger.view');

        // Keep unrecorded collectors separate. The person entering a receipt may be someone else.
        $credits = Payment::query()->toBase()
            ->where('payments.paid_on', '>=', $range->from->toDateString())
            ->where('payments.paid_on', '<', $range->to->addDay()->toDateString())
            ->when($scope !== null, fn ($q) => $q->whereIn('payments.distributor_id', $scope))
            ->when($details, fn ($q) => $q->leftJoin('users as collector', 'collector.id', '=', 'payments.collected_by')
                ->addSelect('collector.name')->groupBy('payments.collected_by', 'collector.name'))
            ->groupBy('payments.type')
            ->selectRaw('payments.type, COUNT(*) AS receipts, SUM(payments.amount) AS amount')
            ->orderByDesc('amount')->get();
        $payments = $credits->where('type', PaymentType::Payment->value);
        $files = $this->sales->files($range->from, $range->to, $scope);

        // Where the claims came from: one row per account and claim type, so a total can be traced to its statements.
        $claims = ! $details ? collect() : Payment::query()->toBase()
            ->join('distributors as d', 'd.id', '=', 'payments.distributor_id')
            ->leftJoin('customers as c', 'c.id', '=', 'payments.customer_id')
            ->whereIn('payments.type', [PaymentType::DiscountClaim->value, PaymentType::BonusClaim->value])
            ->where('payments.paid_on', '>=', $range->from->toDateString())
            ->where('payments.paid_on', '<', $range->to->addDay()->toDateString())
            ->when($scope !== null, fn ($q) => $q->whereIn('payments.distributor_id', $scope))
            ->groupBy('payments.type', 'payments.distributor_id', 'payments.customer_id', 'd.name', 'c.name')
            ->selectRaw('payments.type, payments.distributor_id, payments.customer_id, COALESCE(c.name, d.name) AS name, COUNT(*) AS entries, SUM(payments.amount) AS amount')
            ->orderByDesc('amount')->get()
            ->each(fn ($r) => $r->account = $r->customer_id ? 'c:'.$r->customer_id : 'd:'.$r->distributor_id)
            ->groupBy('type');

        return [
            'range' => $range, 'sales' => $profit['totals'], 'channels' => $profit['channels'],
            'files' => $files, 'salesTotal' => SalesTotal::add($profit['channels']['direct'] ?? [], $files),
            'profitTotal' => SalesTotal::profit($profit['channels']['direct'] ?? [], $files),
            'collected' => round($payments->sum('amount'), 2), 'receipts' => $payments->sum('receipts'),
            'collectors' => $details ? $payments : collect(),
            'discountClaims' => $credits->where('type', PaymentType::DiscountClaim->value)->sum('amount'),
            'bonusClaims' => $credits->where('type', PaymentType::BonusClaim->value)->sum('amount'),
            'claimsByAccount' => $claims,
            'outstanding' => round($debtors->sum('balance'), 2), 'owing' => $debtors->count(),
            'advances' => abs(round($balances->where('balance', '<', 0)->sum('balance'), 2)),
            'debtors' => $details ? $debtors->take(5) : collect(),
            'reps' => $reps['team'], 'credited' => $reps['totals'],
            'unassigned' => $reps['review']->sum('net'),
            'missing' => $reps['coverage']->sum(fn ($file) => $file['missing']->count()),
            'packs' => $stock->sum('closing'), 'value' => $stock->sum('value_cost'),
            'products' => $user->can('stock.view') ? $stock->where('closing', '!=', 0) : collect(),
            'payroll' => $scope === null && $user->can('payroll.view') ? collect($this->payroll->month($period))->sum('net') : null,
        ];
    }
}
