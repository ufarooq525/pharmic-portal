<?php

namespace App\Modules\Ledger\Actions;

use App\Models\User;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;

/** Money received from a distributor or a direct customer: a credit in their ledger. */
class RecordPayment extends Action
{
    public function handle(Account $account, array $data, User $user): Payment
    {
        MonthLock::assertOpen($data['paid_on'], 'its payments');
        $payment = Payment::create($data + ['distributor_id' => $account->distributor->id, 'customer_id' => $account->customer?->id, 'recorded_by' => $user->id]);
        $this->log('Recorded '.strtolower($payment->type->label()), "{$account->name()}: ".fmt_rs($payment->amount)." on {$payment->paid_on->format('j M Y')}".($payment->method ? ' by '.$payment->method->label() : '')
            .($payment->reference ? ", ref {$payment->reference}" : ''));

        return $payment;
    }
}
