<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Payroll\Repositories\SalesmanPay;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records a payment of a salesman's per-pack incentive for one month, up to what is still due. */
class RecordSalesmanPay extends Action
{
    public function __construct(private readonly SalesmanPay $pay) {}

    public function handle(User $salesman, array $data, User $user): void
    {
        $this->transaction(function () use ($salesman, $data, $user) {
            DB::table('users')->where('id', $salesman->id)->lockForUpdate()->first();
            $month = CarbonImmutable::parse($data['period'].'-01');
            MonthLock::assertOpen($month, 'its salesman incentive');
            MonthLock::assertOpen($data['paid_on'], 'this payment');
            if ($this->pay->posted($data['token'])) {
                throw ValidationException::withMessages(['amount' => 'This payment was already recorded. Refresh to see the latest balance.']);
            }
            $row = $this->pay->month($month, $salesman->id)['rows']->get($salesman->id);
            if (! $row || $row['due'] <= 0 || $row['due'] != (float) $data['expected_due'] || $data['amount'] > $row['due']) {
                throw ValidationException::withMessages(['amount' => 'The amount due has changed. Check the latest amount due, then retry with an amount up to that balance.']);
            }

            DB::table('salesman_payments')->insert([
                'user_id' => $salesman->id, 'recorded_by' => $user->id, 'period' => $month->toDateString(),
                'amount' => $data['amount'], 'paid_on' => $data['paid_on'], 'method' => $data['method'],
                'reference' => $data['reference'] ?? null, 'token' => $data['token'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->log('Recorded salesman incentive payment', $salesman->name.', '.$month->format('F Y').', '.fmt_rs($data['amount'], 2).' paid '.$data['paid_on']);
        });
    }
}
