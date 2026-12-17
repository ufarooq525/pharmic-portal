<?php

namespace App\Modules\Payroll\Http\Controllers\Web;

use App\Modules\Payroll\Http\Requests\DistributorIncentivesRequest;
use App\Modules\Payroll\Repositories\DistributorIncentives;
use App\Support\Http\CsvDownload;
use App\Support\Paginate;
use App\Support\Period;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DistributorIncentivesController
{
    public function __invoke(DistributorIncentivesRequest $request, DistributorIncentives $report): View|StreamedResponse
    {
        $period = Period::fromRequest($request);
        $filters = $request->validated();
        $data = $report->report($period, $filters);
        if ($request->boolean('export')) {
            return CsvDownload::make('distributor-preview-'.$period->format('Y-m').'.csv',
                ['Distributor', 'Customer', 'Product', 'Medical rep', 'Gross Rs', 'Discount Rs', 'Net Rs', 'Packs', 'Bonus', 'Rate Rs', 'Preview Rs', 'Status', 'File'],
                $report->rows($data), $data['title']);
        }

        return view('payroll::distributor-incentives', $data + compact('period', 'filters') + ['details' => Paginate::collection($data['lines'])]);
    }
}
