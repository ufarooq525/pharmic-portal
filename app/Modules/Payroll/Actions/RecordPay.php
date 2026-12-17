<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Payroll\Repositories\PayrollLedger;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPay extends Action
{
    public function __construct(private readonly PayrollLedger $ledger, private readonly PayrollRepository $payroll, private readonly MedicalRepRepository $reps) {}

    public function handle(MedicalRep $rep, array $data, User $user): void
    {
        $this->transaction(function () use ($rep, $data, $user) {
            $rep = $this->reps->lock($rep->id);
            $month = CarbonImmutable::parse($data['period'].'-01');
            MonthLock::assertOpen($month, 'its payroll');
            MonthLock::assertOpen($data['paid_on'], 'this payment');
            if ($this->ledger->posted($data['token'])) {
                throw ValidationException::withMessages(['amount' => 'This payment was already recorded. Refresh to see the latest balance.']);
            }
            $salary = $data['kind'] === 'salary';
            if ($salary) {
                $row = $this->payroll->month($month, $rep->id)[0] ?? null;
                if (! $row || ! $row['base'] || $row['due'] != (float) $data['expected_due'] || $data['amount'] > $row['due']) {
                    throw ValidationException::withMessages(['amount' => 'Check the gross salary and latest amount due, then retry with an amount up to that balance.']);
                }
                if (! $row['locked']) {
                    $adjustment = $this->ledger->adjustment($rep->id, $month);
                    $adjustment->frozen_slip = $this->payroll->freeze($month, $row);
                    $adjustment->save();
                }
            } elseif (! $rep->is_active || ! str_starts_with($data['paid_on'], $data['period'].'-')) {
                throw ValidationException::withMessages(['paid_on' => 'Record an advance for an active rep in the month it was paid.']);
            }

            DB::table('payroll_payments')->insert([
                'medical_rep_id' => $rep->id, 'recorded_by' => $user->id, 'period' => $month->toDateString(),
                'kind' => $data['kind'], 'amount' => $data['amount'], 'paid_on' => $data['paid_on'],
                'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'token' => $data['token'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->log($salary ? 'Recorded salary payment' : 'Recorded salary advance', $rep->name.', '.$month->format('F Y').' paid '.$data['paid_on']);
        });
    }
}
