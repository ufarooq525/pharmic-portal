<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Ledger\Http\Requests\DirectStatementRequest;
use App\Modules\Ledger\Repositories\DirectStatement;
use App\Modules\Ledger\Support\StatementRange;
use App\Support\Period;
use App\Support\PerPage;
use Illuminate\View\View;

class DirectStatementController
{
    public function __invoke(DirectStatementRequest $request, DirectStatement $statement): View
    {
        $period = Period::fromRequest($request);
        $range = StatementRange::fromRequest($request) ?? StatementRange::month($period);
        $filters = $request->validated();
        $data = $statement->page($request->user()->visibleDistributorIds(), $range, $filters, PerPage::resolve('page', 25));

        return view('ledger::direct', compact('period', 'range', 'filters') + $data);
    }
}
