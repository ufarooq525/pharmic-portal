<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Ledger\Http\Requests\DirectStatementRequest;
use App\Modules\Ledger\Repositories\DirectStatement;
use App\Modules\Ledger\Repositories\RepSales;
use App\Modules\Ledger\Support\StatementRange;
use App\Support\Http\PdfDocument;
use App\Support\Period;
use App\Support\PerPage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DirectStatementController
{
    public function __invoke(DirectStatementRequest $request, DirectStatement $statement, RepSales $repSales): View|StreamedResponse
    {
        $period = Period::fromRequest($request);
        $range = StatementRange::fromRequest($request) ?? StatementRange::month($period);
        $filters = $request->validated();
        $pdf = $request->query('format') === 'pdf';
        $scope = $request->user()->visibleDistributorIds();
        $data = $statement->page($scope, $range, $filters, $pdf ? null : PerPage::resolve('page', 25));
        // A chosen rep also gets their sales: direct and from distributor files, apart and together.
        $data['repSales'] = $data['rep'] ? $repSales->for($data['rep'], $range->from, $range->to, $scope) : null;
        if ($pdf) {
            $name = $data['rep'] ? $data['reps']->get($data['rep']) : null;

            return PdfDocument::table('direct-sales-'.($name ? str($name)->slug().'-' : '').$range->slug(),
                ['Customer', 'Date', 'Reference', 'Rep share', 'Collector', 'Debit', 'Credit', 'Balance'],
                $data['repSales'] ? [...$repSales->exportRows($data['repSales'], $data['share'] ?? 0), ...$statement->exportRows($data)] : $statement->exportRows($data),
                ($name ? $name.' · Medical rep ledger · ' : 'Direct sales statement · ').$range->label());
        }

        return view('ledger::direct', compact('period', 'range', 'filters') + $data);
    }
}
