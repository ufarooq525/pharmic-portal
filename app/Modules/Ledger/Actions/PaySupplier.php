<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaySupplier extends Action
{
    public function handle(SupplierAccount $supplier, array $data): void
    {
        MonthLock::assertOpen($data['paid_on'], 'supplier payments');
        if ($supplier->opening_on && $data['paid_on'] < $supplier->opening_on->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => 'Choose a payment date on or after the supplier opening date.']);
        }
        $this->transaction(function () use ($supplier, $data) {
            $id = DB::table('supplier_payments')->insertGetId([
                'supplier_account_id' => $supplier->id, 'created_by' => auth()->id(),
                'paid_on' => $data['paid_on'], 'reference' => $data['reference'] ?? null, 'amount' => $data['amount'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->log('Paid supplier', $supplier->name.' · Payment #'.$id.' · Rs '.$data['amount']);
        });
    }
}
