<?php

namespace App\Modules\Payroll\Actions;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Payroll\Models\PayrollAdjustment;
use App\Modules\Payroll\Repositories\PayrollLedger;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class AdjustPayroll extends Action
{
    public function __construct(private readonly PayrollLedger $ledger, private readonly MedicalRepRepository $reps) {}

    public function handle(MedicalRep $rep, CarbonImmutable $period, array $changes): PayrollAdjustment
    {
        return $this->transaction(function () use ($rep, $period, $changes) {
            $rep = $this->reps->lock($rep->id);
            MonthLock::assertOpen($period, 'its payroll');
            $adjustment = $this->ledger->adjustment($rep->id, $period);
            if ($adjustment->frozen_slip || ! $rep->is_active) {
                throw ValidationException::withMessages(['period' => 'This payslip is locked.']);
            }
            if (isset($changes['recovery']) && $changes['recovery'] > $this->ledger->recoverable($rep->id, $period)) {
                throw ValidationException::withMessages(['recovery' => 'Recovery exceeds the advance available for this month. Check amounts already recovered on other slips.']);
            }
            foreach (['allowance', 'deductions'] as $field) {
                if (array_key_exists($field, $changes)) {
                    $changes[$field] ??= 0;
                }
            }
            $adjustment->fill($changes)->save();
            $this->log('Changed payroll', $rep->name.', '.$period->format('F Y'));

            return $adjustment;
        });
    }
}
