<?php

namespace App\Modules\Payroll\Http\Controllers\Web;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Payroll\Actions\AdjustPayroll;
use App\Modules\Payroll\Actions\RecordPay;
use App\Modules\Payroll\Actions\SetPackIncentiveStart;
use App\Modules\Payroll\Http\Requests\AdjustPayrollRequest;
use App\Modules\Payroll\Http\Requests\PackIncentiveStartRequest;
use App\Modules\Payroll\Http\Requests\RecordPayRequest;
use App\Modules\Payroll\Repositories\PackPreviewRepository;
use App\Modules\Payroll\Repositories\SalesmanIncentives;
use App\Modules\Payroll\Repositories\PayrollLedger;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Http\CsvDownload;
use App\Support\Http\PdfDocument;
use App\Support\Paginate;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController
{
    public function __construct(private readonly PayrollRepository $payroll, private readonly PayrollLedger $ledger) {}

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);

        $canEdit = $request->user()->can('payroll.adjust') && ! MonthLock::isClosed($period);
        $editing = $canEdit ? $request->integer('edit') : null;

        return view('payroll::index', [
            'period' => $period,
            'rows' => $this->payroll->month($period),
            'months' => $this->payroll->months(),
            'canEdit' => $canEdit, 'editing' => $editing,
            'recoverable' => $editing ? $this->ledger->recoverable($editing, $period) : 0,
            'paying' => $canEdit ? $request->integer('pay') : null,
            'advance' => $request->boolean('advance'),
        ] + $this->payroll->coverage($period));
    }

    public function packs(Request $request, PackPreviewRepository $preview, SalesmanIncentives $salesmen): View
    {
        $period = Period::fromRequest($request);
        $data = $preview->month($period);
        $data['salesmen'] = $salesmen->month($period, $data['lines']);
        $review = $request->boolean('review');
        $repId = $request->integer('rep');
        $rows = $review ? $data['held'] : $data['lines'];
        if ($repId) {
            $rows = $rows->where('rep_id', $repId);
        }

        return view('payroll::packs', $data + [
            'period' => $period, 'review' => $review, 'repId' => $repId,
            'details' => Paginate::collection($rows, 25, 'page', 'sales'),
        ]);
    }

    public function packStart(PackIncentiveStartRequest $request, SetPackIncentiveStart $action): RedirectResponse
    {
        $action->handle($month = $request->month());

        return back()->with('status', $month ? 'Payroll pays the per-pack incentive from '.$month->format('F Y').'.' : 'Per-pack start cleared. Payroll pays the invoice incentive % again.');
    }

    public function exportPacks(Request $request, PackPreviewRepository $preview): StreamedResponse
    {
        $month = Period::fromRequest($request);
        $lines = $preview->month($month)['lines'];

        return CsvDownload::make('pack-preview-'.$month->format('Y-m').'.csv',
            ['Source', 'Distributor', 'Reference', 'Customer', 'Product', 'Rep', 'Signed packs', 'Bonus', 'Ex-FP per pack', 'Sales at Ex-FP', 'Rs per pack', 'Rate source', 'Reason held', 'Preview Rs'],
            $lines->lazy()->map(fn ($line) => [
                $line['source'], $line['distributor'], $line['reference'], $line['customer'], $line['product'], $line['rep'],
                $line['units'], $line['bonus'], $line['exfp_price'], $line['exfp'], $line['rate'],
                $line['estimated'] ? 'Estimate' : 'Saved', $line['reason'], $line['amount'],
            ]));
    }

    public function adjust(AdjustPayrollRequest $request, MedicalRep $rep, AdjustPayroll $adjust): RedirectResponse
    {
        $period = $request->period();
        $adjust->handle($rep, $period, $request->safe()->except('period'));

        return redirect()->route('payroll.index', ['period' => $period->format('Y-m')])->with('status', "{$rep->name}’s {$period->format('F')} pay is updated.");
    }

    public function record(RecordPayRequest $request, MedicalRep $rep, RecordPay $record): RedirectResponse
    {
        $record->handle($rep, $request->validated(), $request->user());
        $kind = $request->validated('kind') === 'salary' ? 'Salary payment' : 'Advance';

        return redirect()->route('payroll.index', ['period' => $request->validated('period')])->with('status', $kind.' of '.fmt_rs($request->validated('amount'), 2).' recorded for '.$rep->name.'.');
    }

    /** Payslip to print or save as PDF. A medical rep can open only their own. */
    public function payslip(Request $request, MedicalRep $rep): View|StreamedResponse
    {
        $user = $request->user();
        abort_unless(($user->can('payroll.view') && $user->visibleDistributorIds() === null) || (int) $user->medical_rep_id === $rep->id, 403);
        $period = Period::fromRequest($request);
        $row = $this->payroll->month($period, $rep->id)[0] ?? abort(404);

        $data = ['period' => $period, 'row' => $row, 'breakdown' => $this->payroll->breakdown($period, $rep->id), 'staff' => $user->can('payroll.view') && $user->visibleDistributorIds() === null] + $this->ledger->statement($rep->id, $period);

        return $request->query('format') === 'pdf'
            ? PdfDocument::render('payroll::payslip', $data, 'payslip-'.$rep->id.'-'.$period->format('Y-m'))
            : view('payroll::payslip', $data);
    }
}
