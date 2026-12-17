<?php

namespace App\Modules\Ledger\Actions;

use App\Models\User;
use App\Modules\Ledger\Repositories\AllocationRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Ledger\Support\PaymentSplit;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplyReceipt extends Action
{
    public function __construct(private readonly AllocationRepository $allocations) {}

    /** An existing advance is matched today. A new receipt posts on its payment date. */
    public function handle(Account $account, int $paymentId, array $input, User $user, bool $new = false): int
    {
        return $this->transaction(function () use ($account, $paymentId, $input, $user, $new) {
            $this->allocations->lockAccount($account);
            $receipt = $this->allocations->receipt($account, $paymentId, true);
            $date = $new ? $receipt->paid_on->toDateString() : today()->toDateString();
            MonthLock::assertOpen($date, 'invoice matching');
            $invoices = $this->allocations->invoices($account, $date, true);
            $available = PaymentSplit::paisa($receipt->amount);
            if (! $new) {
                $available = $this->allocations->receipts($account, $date)->get($paymentId)['free'] ?? 0;
            }
            $manual = ($input['allocation'] ?? 'oldest') === 'manual';
            $requested = array_filter($input['matches'] ?? [], fn ($value) => (float) $value > 0);
            if (($input['allocation'] ?? '') === 'account' || ($manual && (! $requested || array_diff_key($requested, $invoices->all())))) {
                throw ValidationException::withMessages(['matches' => 'Choose open invoices on this account dated on or before the matching date.']);
            }

            $rows = [];
            $remaining = $available;
            foreach ($invoices as $id => $invoice) {
                $amount = $manual ? PaymentSplit::paisa($requested[$id] ?? 0) : min($remaining, $invoice['due']);
                if ($amount <= 0) {
                    continue;
                }
                if ($amount > $remaining || $amount > $invoice['due']) {
                    throw ValidationException::withMessages(['matches' => "Check {$invoice['number']}. The amount exceeds the invoice balance or available payment."]);
                }
                foreach (PaymentSplit::shares($amount, $invoice['shares']) as $rep => $share) {
                    $rows[] = ['payment_id' => $paymentId, 'invoice_id' => $id, 'medical_rep_id' => $rep ?: null,
                        'paisa' => $share, 'applied_on' => $date, 'applied_by' => $user->id, 'created_at' => now()];
                }
                $remaining -= $amount;
            }

            if (! $rows && ! $new) {
                throw ValidationException::withMessages(['matches' => 'No unmatched payment or open invoice remains. Refresh the account.']);
            }
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('invoice_allocations')->insert($chunk);
            }
            $matched = $available - $remaining;
            if ($matched > 0) {
                $this->log('Matched receipt', $account->name()." · Entry #{$paymentId} · ".fmt_rs($matched / 100, 2).' · '.$date);
            }

            return $matched;
        });
    }
}
