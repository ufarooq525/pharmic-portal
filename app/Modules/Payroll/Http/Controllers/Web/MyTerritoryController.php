<?php

namespace App\Modules\Payroll\Http\Controllers\Web;

use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Http\Requests\RepPerformanceRequest;
use App\Modules\Sales\Repositories\RepPerformanceRepository;
use App\Support\Period;
use Illuminate\View\View;

class MyTerritoryController
{
    public function __invoke(RepPerformanceRequest $request, PayrollRepository $payroll, RepPerformanceRepository $performance): View
    {
        $period = Period::fromRequest($request);
        $user = $request->user();
        $profile = $user->medicalRep()->with('territory')->firstOrFail();
        $report = $performance->report($request->range(), $user->visibleDistributorIds(), $profile->id, personal: true, ledger: false, preview: false);

        return view('payroll::my', $report + [
            'period' => $period, 'profile' => $profile, 'pay' => $payroll->month($period, $profile->id)[0] ?? null,
        ]);
    }
}
