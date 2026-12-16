<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Sales\Http\Requests\ReportRequest;
use App\Modules\Sales\Repositories\DashboardRepository;
use App\Modules\Sales\Support\MonthLock;
use Illuminate\View\View;

class DashboardPageController
{
    /** Same distributor, product and rep filters as the reports, so both screens agree. */
    public function __invoke(ReportRequest $request, DashboardRepository $dashboard, DistributorRepository $distributors, ProductRepository $products, MedicalRepRepository $reps, InvoiceRepository $invoices, LedgerRepository $ledger): View
    {
        $period = $request->period();
        $user = $request->user();
        $scope = $user->visibleDistributorIds();

        $board = $request->routeIs('workspace.board');
        $home = $request->routeIs('dashboard');
        $recent = ($home || $board) && $user->can('invoices.view') ? $invoices->recent($period, $scope) : null;
        $collections = $board && $user->can('ledger.view')
            ? collect($ledger->month($period, $scope))->where('balance', '>', 0)->sortByDesc('balance')
            : null;

        return view('sales::dashboard', compact('period', 'home', 'board', 'recent', 'collections')
            + $dashboard->for($period, $scope, $request->filters())
            + ['money' => $home ? $dashboard->money($period, $scope, withPayroll: $user->can('payroll.view') && $scope === null) : null]
            + ['closedMonth' => MonthLock::find($period), 'canClose' => $user->can('months.close')]
            + ['options' => [
                'distributor' => ['All distributors', $distributors->visible($scope, ['id', 'name'], withDirect: true)],
                'rep' => ['All medical reps', $reps->all(['id', 'name'], orderBy: 'name')],
                'product' => ['All products', $products->all(['id', 'name'], orderBy: 'name')],
            ]]);
    }
}
