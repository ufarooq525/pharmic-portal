<?php

namespace App\Modules\Payroll\Http\Controllers\Web;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Payroll\Actions\AdjustPayroll;
use App\Modules\Payroll\Http\Requests\AdjustPayrollRequest;
use App\Modules\Payroll\Repositories\PackPreviewRepository;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Support\Http\CsvDownload;
use App\Support\Paginate;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController
{
    public function __construct(private readonly PayrollRepository $payroll) {}

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);

        return view('payroll::index', [
            'period' => $period,
            'rows' => $this->payroll->month($period),
            'months' => $this->payroll->months(),
            'canEdit' => $request->user()->can('payroll.adjust'),
            'editing' => $request->integer('edit') ?: null,
        ] + $this->payroll->coverage($period));
    }

    public function packs(Request $request, PackPreviewRepository $preview): View
    {
        $period = Period::fromRequest($request);
        $data = $preview->month($period);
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

    public function exportPacks(Request $request, PackPreviewRepository $preview): StreamedResponse
    {
        $month = Period::fromRequest($request);
        $lines = $preview->month($month)['lines'];

        return CsvDownload::make('pack-preview-'.$month->format('Y-m').'.csv',
            ['Source', 'Distributor', 'Reference', 'Customer', 'Product', 'Rep', 'Signed packs', 'Bonus', 'DP / Ex-FP', 'Sales at Ex-FP', 'Rs per pack', 'Rate source', 'Reason held', 'Preview Rs'],
            $lines->lazy()->map(fn ($line) => [
                $line['source'], $line['distributor'], $line['reference'], $line['customer'], $line['product'], $line['rep'],
                $line['units'], $line['bonus'], $line['exfp_price'], $line['exfp'], $line['rate'],
                $line['estimated'] ? 'Estimate' : 'Saved', $line['reason'], $line['amount'],
            ]));
    }

    public function adjust(AdjustPayrollRequest $request, MedicalRep $rep, AdjustPayroll $adjust): RedirectResponse
    {
        $period = $request->period();
        $adjust->handle($rep, $period, (float) $request->validated('allowance'), (float) $request->validated('deductions'), $request->validated('note'));

        return redirect()->route('payroll.index', ['period' => $period->format('Y-m')])->with('status', "{$rep->name}’s {$period->format('F')} pay is updated.");
    }

    /** Payslip to print or save as PDF. A medical rep can open only their own. */
    public function payslip(Request $request, MedicalRep $rep): View
    {
        $user = $request->user();
        abort_unless(($user->can('payroll.view') && $user->visibleDistributorIds() === null) || (int) $user->medical_rep_id === $rep->id, 403);
        $period = Period::fromRequest($request);
        $row = $this->payroll->month($period, $rep->id)[0] ?? abort(404);

        return view('payroll::payslip', ['period' => $period, 'row' => $row, 'breakdown' => $this->payroll->breakdown($period, $rep->id)]);
    }
}
