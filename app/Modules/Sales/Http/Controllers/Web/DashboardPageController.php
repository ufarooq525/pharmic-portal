<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Sales\Http\Requests\SalesOverviewRequest;
use App\Modules\Sales\Repositories\BusinessOverviewRepository;
use App\Modules\Sales\Repositories\DashboardRepository;
use App\Modules\Sales\Support\ReportRange;
use App\Modules\Sales\Support\MonthLock;
use Illuminate\View\View;

class DashboardPageController
{
    /** Only the business overview changes range. Tasks and closing stay on the working month. */
    public function __invoke(SalesOverviewRequest $request, DashboardRepository $dashboard, InvoiceRepository $invoices, LedgerRepository $ledger, BusinessOverviewRepository $overview): View
    {
        $period = $request->period();
        $user = $request->user();
        $scope = $user->visibleDistributorIds();

        $board = $request->routeIs('workspace.board');
        $home = $request->routeIs('dashboard');
        $business = $home ? $overview->for(ReportRange::fromRequest($request, $period), $user) : null;
        if ($home && $request->boolean('present')) {
            return view('sales::presentation', compact('period', 'business', 'user'));
        }
        $recent = ($home || $board) && $user->can('invoices.view') ? $invoices->recent($period, $scope) : null;
        $collections = $board && $user->can('ledger.view')
            ? collect($ledger->month($period, $scope))->where('balance', '>', 0)->sortByDesc('balance')
            : null;

        return view('sales::dashboard', compact('period', 'home', 'board', 'recent', 'collections', 'business')
            + $dashboard->for($period, $scope)
            + ['invoiceMonths' => $home ? $dashboard->invoiceMonths($period, $scope) : []]
            + ['closedMonth' => MonthLock::find($period), 'canClose' => $canClose = $user->can('months.close')]
            // What closing the month locks, shown in the Close drawer (M11). Only counted for those who can close.
            + ['locks' => $canClose ? [
                'invoices' => Invoice::whereDate('period', $period)->count(),
                'payments' => Payment::whereBetween('paid_on', [$period->startOfMonth()->toDateString(), $period->endOfMonth()->toDateString()])->count(),
                'payroll' => MedicalRep::where('is_active', true)->count(),
            ] : null]
        );
    }
}
