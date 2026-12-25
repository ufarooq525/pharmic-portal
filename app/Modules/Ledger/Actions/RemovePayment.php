<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\AllocationRepository;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemovePayment extends Action
{
    public function __construct(private readonly AllocationRepository $allocations) {}

    public function handle(Payment $payment): void
    {
        $this->transaction(function () use ($payment) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            foreach ($this->allocations->matchDates($payment->id) as $date) {
                MonthLock::assertOpen($date, 'invoice matching');
            }
            MonthLock::assertOpen($payment->paid_on, 'its payments');
            if ($payment->cash_challan_id) {
                $number = DB::table('cash_challans')->where('id', $payment->cash_challan_id)->value('number');
                throw ValidationException::withMessages(['payment' => "This cash is on challan {$number}. Cancel the challan first (a received challan can't be changed)."]);
            }
            $payment->loadMissing(['distributor:id,name', 'customer:id,name'])->delete();
            $this->log('Removed payment', ($payment->customer?->name ?? $payment->distributor->name).': '.fmt_rs($payment->amount).' of '.$payment->paid_on->format('j M Y'));
        });
    }
}
