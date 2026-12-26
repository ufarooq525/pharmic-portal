<?php

namespace App\Modules\Payroll\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class RecordSalesmanPayRequest extends FormRequest
{
    protected ?Permission $permission = Permission::PayrollAdjust;

    public function rules(): array
    {
        return [
            'period' => ['required', 'date_format:Y-m'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'method' => ['required', 'in:cash,bank,cheque,mobile'],
            'reference' => ['nullable', 'string', 'max:120'],
            'token' => ['required', 'uuid'],
            'expected_due' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
        ];
    }
}
