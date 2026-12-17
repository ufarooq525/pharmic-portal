<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Sales\Http\Requests\RepPerformanceRequest;
use App\Modules\Sales\Repositories\RepPerformanceRepository;
use App\Support\Http\CsvDownload;
use App\Support\Period;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RepPerformanceController
{
    public function __construct(private readonly RepPerformanceRepository $performance) {}

    private function data(RepPerformanceRequest $request): array
    {
        $user = $request->user();

        return $this->performance->report($request->range(), $user->visibleDistributorIds(), $request->integer('rep') ?: null,
            personal: false, ledger: $user->can('ledger.view'), preview: $request->canPreview(), wholeFiles: $request->boolean('whole_files'));
    }

    public function show(RepPerformanceRequest $request): View
    {
        return view('sales::performance', $this->data($request) + ['period' => Period::fromRequest($request)]);
    }

    public function export(RepPerformanceRequest $request): StreamedResponse
    {
        $data = $this->data($request);
        $range = $data['range'];
        $columns = ['direct' => 'Direct net TP', 'reported' => 'Distributor customer net TP', 'gross' => 'Gross TP', 'discount' => 'Discount', 'net' => 'Net TP',
            'units' => 'Units', 'bonus' => 'Bonus', 'exfp' => 'Sales Ex-FP', 'eligible' => 'Eligible Ex-FP', 'assigned' => 'Assigned now', 'bought' => 'Bought', 'held' => 'Lines held'];
        if ($data['preview']) {
            $columns += ['preview' => 'Pack preview Rs', 'estimated' => 'Estimated lines'];
        }
        if ($data['totals']['outstanding'] !== null) {
            $columns += ['outstanding' => 'Direct outstanding at cutoff'];
        }
        $rows = [];
        foreach (['Total' => [['name' => $data['roster']->get($data['rep'], 'All credited sales')] + $data['totals']],
            'Source' => $data['sources'], 'Rep' => $data['team'], 'Month' => $data['months'], 'Product' => $data['products'], 'Customer' => $data['customers'],
            'Unassigned (excluded)' => $data['review']] as $section => $items) {
            foreach ($items as $row) {
                $rows[] = [$range->from->toDateString(), $range->to->toDateString(), $section, $row['name'], $row['distributor'] ?? '',
                    ...array_map(fn ($key) => $row[$key] ?? '', array_keys($columns))];
            }
        }

        return CsvDownload::make('rep-performance-'.$range->slug().'.csv', ['From', 'Through', 'Section', 'Name', 'Distributor', ...array_values($columns)], $rows);
    }
}
