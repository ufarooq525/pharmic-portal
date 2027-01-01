<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Support\Http\Requests\FormRequest;

class SupplierEntryRequest extends FormRequest
{
    public function rules(): array
    {
        $date = ['required', 'date_format:Y-m-d', 'before_or_equal:today'];
        $money = ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'];

        return match ($this->route()->getName()) {
            'suppliers.store' => [
                'name' => ['required', 'string', 'max:150', 'unique:supplier_accounts,name'],
                'opening_on' => ['nullable', ...array_slice($date, 1)],
                'opening_balance' => ['nullable', ...array_slice($money, 1)],
                'direction' => ['nullable', 'in:due,advance'],
            ],
            'suppliers.pay', 'suppliers.payments.update' => ['paid_on' => $date, 'amount' => [...$money, 'gt:0'], 'reference' => ['nullable', 'string', 'max:100']],
            'suppliers.link' => ['supplier_account_id' => ['required', 'integer', 'exists:supplier_accounts,id']],
            default => ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])]],
        };
    }
}
