<?php

namespace App\Modules\Payroll\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

class AdjustPayrollRequest extends FormRequest
{
    protected ?Permission $permission = Permission::PayrollAdjust;

    private const EXTRAS = ['expenses', 'mobile', 'miscellaneous', 'employee_pf', 'company_pf', 'recovery'];

    public function rules(): array
    {
        $money = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'];

        return array_fill_keys(self::EXTRAS, $money) + [
            'period' => ['required', 'date_format:Y-m'],
            'allowance' => $money,
            'deductions' => $money,
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function period(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $this->validated('period'));
    }
}
