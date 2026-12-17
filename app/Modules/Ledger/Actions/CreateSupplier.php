<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Validation\ValidationException;

class CreateSupplier extends Action
{
    public function handle(array $data): SupplierAccount
    {
        return $this->transaction(function () use ($data) {
            $balance = (float) ($data['opening_balance'] ?? 0);
            if ($balance) {
                abort_unless(auth()->user()->can('months.openings'), 403);
                if (empty($data['opening_on'])) {
                    throw ValidationException::withMessages(['opening_on' => 'Choose the opening date.']);
                }
                MonthLock::assertOpenFrom($data['opening_on'], 'the opening balance');
            }
            $supplier = SupplierAccount::create([
                'name' => $data['name'],
                'opening_on' => $balance ? $data['opening_on'] : null,
                'opening_balance' => ($data['direction'] ?? '') === 'advance' ? -$balance : $balance,
            ]);
            $this->log('Added supplier', $supplier->name.' · Opening Rs '.$supplier->opening_balance);

            return $supplier;
        });
    }
}
