<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Sales\Actions\SaveDistributorOpening;
use App\Modules\Sales\Http\Requests\DistributorOpeningRequest;
use App\Modules\Sales\Http\Requests\SalesOverviewRequest;
use App\Modules\Sales\Repositories\DistributorStockRepository;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DistributorStockController
{
    public function index(SalesOverviewRequest $request, DistributorRepository $accounts, DistributorStockRepository $stock): View
    {
        $distributors = $accounts->visible($request->user()->visibleDistributorIds(), ['id', 'name']);
        $distributor = $request->filled('distributor')
            ? $distributors->find($request->integer('distributor')) ?? abort(404)
            : $distributors->first();
        $period = $request->period();
        $locked = MonthLock::isClosed($period);

        return view('sales::distributor-stock', compact('distributors', 'distributor', 'period', 'locked')
            + ($distributor ? $stock->month($distributor, $period) : []));
    }

    public function store(DistributorOpeningRequest $request, Distributor $distributor, SaveDistributorOpening $save): RedirectResponse
    {
        $period = $request->validated('period');
        $save->handle($distributor, CarbonImmutable::createFromFormat('!Y-m', $period), $request->validated('entries'));

        return redirect()->route('sales.stock', ['distributor' => $distributor->id, 'period' => $period])
            ->with('status', 'Opening counts saved for '.$distributor->name.'.');
    }
}
