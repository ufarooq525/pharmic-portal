<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Sales\Actions\SaveDistributorOpening;
use App\Modules\Sales\Http\Requests\DistributorOpeningRequest;
use App\Modules\Sales\Http\Requests\SalesOverviewRequest;
use App\Modules\Sales\Repositories\DistributorStockRepository;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Http\PdfDocument;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DistributorStockController
{
    public function index(SalesOverviewRequest $request, DistributorRepository $accounts, DistributorStockRepository $stock): View|StreamedResponse
    {
        $distributors = $accounts->visible($request->user()->visibleDistributorIds(), ['id', 'name']);
        $distributor = $request->filled('distributor')
            ? $distributors->find($request->integer('distributor')) ?? abort(404)
            : $distributors->first();
        $period = $request->period();
        $locked = MonthLock::isClosed($period);

        $data = $distributor ? $stock->month($distributor, $period) : [];
        if ($distributor && $request->query('format') === 'pdf') {
            return PdfDocument::table('distributor-stock-'.$period->format('Y-m'),
                ['Product', 'Opening', 'Net deliveries', 'Sold', 'Expected closing', 'Reported closing', 'Difference'],
                collect($data['rows'])->map(fn ($row) => array_map(fn ($key) => $row[$key] ?? 'Unknown', ['name', 'opening', 'incoming', 'sold', 'closing', 'actual', 'gap'])),
                $distributor->name.' · Stock in packs including bonus · '.$period->format('F Y'));
        }

        return view('sales::distributor-stock', compact('distributors', 'distributor', 'period', 'locked')
            + $data);
    }

    public function store(DistributorOpeningRequest $request, Distributor $distributor, SaveDistributorOpening $save): RedirectResponse
    {
        $period = $request->validated('period');
        $save->handle($distributor, CarbonImmutable::createFromFormat('!Y-m', $period), $request->validated('entries'));

        return redirect()->route('sales.stock', ['distributor' => $distributor->id, 'period' => $period])
            ->with('status', 'Opening counts saved for '.$distributor->name.'.');
    }
}
