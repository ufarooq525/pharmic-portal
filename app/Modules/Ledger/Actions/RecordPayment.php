<?php

namespace App\Modules\Ledger\Actions;

use App\Models\User;
use App\Modules\Ledger\Enums\PaymentType;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Repositories\AllocationRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;

/** Money received from a distributor or a direct customer: a credit in their ledger. */
class RecordPayment extends Action
{
    public function __construct(private readonly ApplyReceipt $match, private readonly AllocationRepository $allocations) {}

    public function handle(Account $account, array $data, User $user, array $matching = []): Payment
    {
        return $this->transaction(function () use ($account, $data, $user, $matching) {
            $this->allocations->lockAccount($account);
            MonthLock::assertOpen($data['paid_on'], 'its payments');
            $payment = Payment::create($data + ['distributor_id' => $account->distributor->id, 'customer_id' => $account->customer?->id, 'recorded_by' => $user->id]);
            $this->log('Recorded '.strtolower($payment->type->label()), "{$account->name()}: ".fmt_rs($payment->amount)." on {$payment->paid_on->format('j M Y')}".($payment->method ? ' by '.$payment->method->label() : '')
                .($payment->reference ? ", ref {$payment->reference}" : ''));

            if ($payment->type === PaymentType::Payment && ($matching['allocation'] ?? 'oldest') !== 'account') {
                $this->match->handle($account, $payment->id, $matching, $user, true);
            }

            return $payment;
        });
    }
}
