<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrects a supplier payment entered wrongly (date, amount or reference), or removes it. Both the month it
 * was in and the month it moves to must be open. The activity log keeps what it was and what it became.
 */
class EditSupplierPayment extends Action
{
    /** @param array{paid_on: string, amount: float|string, reference?: ?string} $data */
    public function update(SupplierAccount $supplier, int $paymentId, array $data): void
    {
        $this->transaction(function () use ($supplier, $paymentId, $data) {
            $was = $this->payment($supplier, $paymentId);
            MonthLock::assertOpen($was->paid_on, 'its supplier payments');
            MonthLock::assertOpen($data['paid_on'], 'its supplier payments');
            if ($supplier->opening_on && $data['paid_on'] < $supplier->opening_on->toDateString()) {
                throw ValidationException::withMessages(['paid_on' => 'Choose a payment date on or after the supplier opening date.']);
            }

            $now = ['paid_on' => $data['paid_on'], 'amount' => round((float) $data['amount'], 2), 'reference' => filled($data['reference'] ?? null) ? trim($data['reference']) : null];
            $changes = [];
            if (substr($was->paid_on, 0, 10) !== $now['paid_on']) {
                $changes[] = 'date '.$this->day($was->paid_on).' → '.$this->day($now['paid_on']);
            }
            if (abs((float) $was->amount - $now['amount']) > 0.001) {
                $changes[] = 'amount '.fmt_rs($was->amount, 2).' → '.fmt_rs($now['amount'], 2);
            }
            if ((string) $was->reference !== (string) $now['reference']) {
                $changes[] = 'reference “'.($was->reference ?? '').'” → “'.($now['reference'] ?? '').'”';
            }
            if (! $changes) {
                return;
            }

            DB::table('supplier_payments')->where('id', $paymentId)->update($now + ['updated_at' => now()]);
            $this->log('Edited supplier payment', $supplier->name.' · Payment #'.$paymentId.': '.implode('; ', $changes));
        });
    }

    public function remove(SupplierAccount $supplier, int $paymentId): void
    {
        $this->transaction(function () use ($supplier, $paymentId) {
            $was = $this->payment($supplier, $paymentId);
            MonthLock::assertOpen($was->paid_on, 'its supplier payments');
            DB::table('supplier_payments')->where('id', $paymentId)->delete();
            $this->log('Removed supplier payment', $supplier->name.' · Payment #'.$paymentId.': '.fmt_rs($was->amount, 2).' of '.$this->day($was->paid_on)
                .($was->reference ? ', reference “'.$was->reference.'”' : ''));
        });
    }

    private function payment(SupplierAccount $supplier, int $id): object
    {
        return DB::table('supplier_payments')->where('supplier_account_id', $supplier->id)->where('id', $id)->lockForUpdate()->first()
            ?? abort(404);
    }

    private function day(string $date): string
    {
        return CarbonImmutable::parse($date)->format('j M Y');
    }
}
