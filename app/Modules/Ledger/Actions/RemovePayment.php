<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Models\Payment;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;

class RemovePayment extends Action
{
    public function handle(Payment $payment): void
    {
        MonthLock::assertOpen($payment->paid_on, 'its payments');
        $payment->loadMissing(['distributor:id,name', 'customer:id,name'])->delete();
        $this->log('Removed payment', ($payment->customer?->name ?? $payment->distributor->name).': '.fmt_rs($payment->amount).' of '.$payment->paid_on->format('j M Y'));
    }
}
