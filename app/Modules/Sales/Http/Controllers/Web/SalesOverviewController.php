<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Sales\Http\Requests\SalesOverviewRequest;
use App\Modules\Sales\Repositories\DashboardRepository;
use App\Modules\Sales\Repositories\SalesOverviewRepository;
use App\Support\Http\CsvDownload;
use App\Support\Paginate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every sale of the month in one place: by distributor, direct customers, distributors' customers. */
class SalesOverviewController
{
    public function __construct(private readonly SalesOverviewRepository $overview) {}

    public function index(SalesOverviewRequest $request, DashboardRepository $dashboard, DistributorRepository $distributors, ProductRepository $products, MedicalRepRepository $reps): View
    {
        $period = $request->period();
        $filters = $request->filters();
        if ($request->routeIs('sales.analysis')) {
            $view = 'analysis';
            $data = ['analytics' => $dashboard->for($period, $filters['scope'], $filters)];
        } else {
            $view = $this->view($request->query('view'));
            $data = $this->overview->build($view, $period, $filters);
            $data['rows'] = Paginate::collection($data['rows'], 50);
            $data['headline'] = $this->overview->totals($period, $filters);
        }

        return view('sales::overview', $data + [
            'view' => $view,
            'views' => SalesOverviewRepository::VIEWS,
            'period' => $period,
            'filters' => $filters,
            'distributors' => $distributors->visible($filters['scope'], ['id', 'name']),
            'products' => $products->all(['id', 'name'], orderBy: 'name'),
            'reps' => $reps->all(['id', 'name'], orderBy: 'name'),
        ]);
    }

    public function export(SalesOverviewRequest $request): StreamedResponse
    {
        $view = $this->view($request->query('view'));
        $period = $request->period();
        $data = $this->overview->build($view, $period, $request->filters());
        $keys = array_keys($data['columns']);
        $rows = array_map(fn ($row) => array_map(fn ($key) => $row[$key] ?? '', $keys), $data['rows']);
        $rows[] = array_map(fn ($key) => $key === $keys[0] ? 'Total' : ($data['totals'][$key] ?? ''), $keys);

        return CsvDownload::make("pharmic-sales-{$view}-{$period->format('Y-m')}.csv", array_column($data['columns'], 0), $rows);
    }

    private function view(mixed $view): string
    {
        return is_string($view) && array_key_exists($view, SalesOverviewRepository::VIEWS) ? $view : 'distributors';
    }
}
