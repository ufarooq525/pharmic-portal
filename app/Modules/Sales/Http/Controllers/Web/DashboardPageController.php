<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Sales\Http\Requests\ReportRequest;
use App\Modules\Sales\Repositories\DashboardRepository;
use App\Modules\Sales\Support\MonthLock;
use Illuminate\View\View;

class DashboardPageController
{
    /** Same distributor, product and rep filters as the reports, so both screens agree. */
    public function __invoke(ReportRequest $request, DashboardRepository $dashboard, DistributorRepository $distributors, ProductRepository $products, MedicalRepRepository $reps): View
    {
        $period = $request->period();
        $user = $request->user();
        $scope = $user->visibleDistributorIds();

        return view('sales::dashboard', ['period' => $period]
            + $dashboard->for($period, $scope, $request->filters())
            + ['money' => $dashboard->money($period, $scope, withPayroll: $user->can('payroll.view') && $scope === null)]
            + ['closedMonth' => MonthLock::find($period), 'canClose' => $canClose = $user->can('months.close')]
            // What closing the month locks, shown in the Close drawer (M11). Only counted for those who can close.
            + ['locks' => $canClose ? [
                'invoices' => \App\Modules\Billing\Models\Invoice::whereDate('period', $period)->count(),
                'payments' => \App\Modules\Ledger\Models\Payment::whereBetween('paid_on', [$period->startOfMonth()->toDateString(), $period->endOfMonth()->toDateString()])->count(),
                'payroll' => \App\Modules\Distribution\Models\MedicalRep::where('is_active', true)->count(),
            ] : null]
            + ['options' => [
                'distributor' => ['All distributors', $distributors->visible($scope, ['id', 'name'], withDirect: true)],
                'rep' => ['All medical reps', $reps->all(['id', 'name'], orderBy: 'name')],
                'product' => ['All products', $products->all(['id', 'name'], orderBy: 'name')],
            ]]);
    }
}
