<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Ledger\Http\Requests\DirectStatementRequest;
use App\Modules\Ledger\Repositories\DirectStatement;
use App\Modules\Ledger\Support\StatementRange;
use App\Support\Http\PdfDocument;
use App\Support\Period;
use App\Support\PerPage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DirectStatementController
{
    public function __invoke(DirectStatementRequest $request, DirectStatement $statement): View|StreamedResponse
    {
        $period = Period::fromRequest($request);
        $range = StatementRange::fromRequest($request) ?? StatementRange::month($period);
        $filters = $request->validated();
        $pdf = $request->query('format') === 'pdf';
        $data = $statement->page($request->user()->visibleDistributorIds(), $range, $filters, $pdf ? null : PerPage::resolve('page', 25));
        if ($pdf) {
            return PdfDocument::table('direct-sales-'.$range->slug(),
                ['Customer', 'Date', 'Reference', 'Rep share', 'Collector', 'Debit', 'Credit', 'Balance'],
                $statement->exportRows($data), 'Direct sales statement · '.$range->label());
        }

        return view('ledger::direct', compact('period', 'range', 'filters') + $data);
    }
}
