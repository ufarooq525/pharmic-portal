<?php

namespace App\Modules\Ledger\Http\Controllers\Web;

use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Http\Requests\DirectStatementRequest;
use App\Modules\Ledger\Repositories\AccountDirectory;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Repositories\RepCustomerLedger;
use App\Modules\Ledger\Support\StatementRange;
use App\Support\Http\PdfDocument;
use App\Support\Period;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One direct customer's ledger for one medical rep: the rep's invoices and the receipts matched to them. */
class RepCustomerLedgerController
{
    public function __invoke(DirectStatementRequest $request, int $rep, Customer $customer, AccountDirectory $directory, RepCustomerLedger $ledger): View|StreamedResponse
    {
        $direct = $directory->visibleDirectId($request->user()->visibleDistributorIds()) ?? abort(404);
        abort_unless($customer->distributor_id === $direct, 404);
        $repName = $rep === 0 ? 'Unassigned' : MedicalRep::query()->findOrFail($rep)->name;
        $period = Period::fromRequest($request);
        $range = StatementRange::fromRequest($request) ?? StatementRange::month($period);
        $statement = $ledger->statement($customer, $rep, $range);
        $reconcile = $ledger->reconcile($customer, $range->to->toDateString());

        if ($request->query('format') === 'pdf') {
            // Plain numbers, so the download right-aligns them like the other statements.
            $rs = fn (int $paisa) => $paisa ? sprintf('%.2f', $paisa / 100) : '';
            $balance = fn (int $paisa) => sprintf('%.2f', abs($paisa) / 100).($paisa < 0 ? ' Cr' : ' Dr');
            $rows = [['Opening balance', $range->from->format('d-m-Y'), '', '', '', '', '', $balance($statement['opening'])]];
            foreach ($statement['rows'] as $e) {
                $rows[] = [LedgerRepository::TYPES[$e->type], substr($e->date, 8, 2).'-'.substr($e->date, 5, 2).'-'.substr($e->date, 0, 4),
                    $e->reference ?: 'Entry #'.$e->id, (string) $e->detail, (string) $e->collector, $rs($e->debit), $rs($e->credit), $balance($e->balance)];
            }
            $rows[] = ['Closing balance', $range->to->format('d-m-Y'), '', '', '', $rs($statement['debit']), $rs($statement['credit']), $balance($statement['closing'])];
            $rows[] = ['Customer account balance', $range->to->format('d-m-Y'), '', 'All reps and the account', '', '', '', $balance($reconcile['balance'])];

            return PdfDocument::table('rep-ledger-'.str($repName)->slug().'-'.str($customer->name)->slug().'-'.$range->slug(),
                ['Entry', 'Date', 'Reference', 'Details', 'Collector', 'Debit', 'Credit', 'Balance'], $rows,
                $repName.' · '.$customer->billingLabel().' · '.$range->label());
        }

        return view('ledger::rep-customer', compact('period', 'range', 'customer', 'rep', 'repName', 'statement', 'reconcile')
            + ['reps' => MedicalRep::query()->whereIn('id', array_keys($reconcile['reps']))->pluck('name', 'id')]);
    }
}
