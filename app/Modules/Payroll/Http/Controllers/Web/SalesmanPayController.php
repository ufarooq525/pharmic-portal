<?php

namespace App\Modules\Payroll\Http\Controllers\Web;

use App\Models\User;
use App\Modules\Payroll\Actions\RecordSalesmanPay;
use App\Modules\Payroll\Http\Requests\RecordSalesmanPayRequest;
use App\Modules\Payroll\Repositories\SalesmanPay;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Http\PdfDocument;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rep payroll → Salesmen: each salesman's per-pack incentive for the month, what was paid and what is due. */
class SalesmanPayController
{
    public function __construct(private readonly SalesmanPay $pay) {}

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $canEdit = $request->user()->can('payroll.adjust') && ! MonthLock::isClosed($period);

        return view('payroll::salesmen', $this->pay->month($period) + [
            'period' => $period, 'canEdit' => $canEdit, 'closed' => MonthLock::isClosed($period),
            'paying' => $canEdit ? $request->integer('pay') : null,
        ]);
    }

    public function record(RecordSalesmanPayRequest $request, User $salesman, RecordSalesmanPay $record): RedirectResponse
    {
        $record->handle($salesman, $request->validated(), $request->user());

        return redirect()->route('payroll.salesmen', ['period' => $request->validated('period')])
            ->with('status', 'Payment of '.fmt_rs($request->validated('amount'), 2).' recorded for '.$salesman->name.'.');
    }

    /** Incentive slip to print or save as PDF. */
    public function slip(Request $request, User $salesman): View|StreamedResponse
    {
        $period = Period::fromRequest($request);
        $row = $this->pay->month($period, $salesman->id)['rows']->get($salesman->id) ?? abort(404);
        $data = ['period' => $period, 'row' => $row, 'payments' => $this->pay->payments($salesman->id, $period)];

        return $request->query('format') === 'pdf'
            ? PdfDocument::render('payroll::salesman-slip', $data, 'salesman-incentive-'.$salesman->id.'-'.$period->format('Y-m'))
            : view('payroll::salesman-slip', $data);
    }
}
