<?php

namespace App\Modules\Payroll\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

/** The first month payroll pays per pack. Blank clears it. */
class PackIncentiveStartRequest extends FormRequest
{
    protected ?Permission $permission = Permission::PayrollAdjust;

    public function rules(): array
    {
        return ['starts' => ['nullable', 'date_format:Y-m']];
    }

    public function month(): ?CarbonImmutable
    {
        return $this->filled('starts') ? CarbonImmutable::createFromFormat('!Y-m', $this->validated('starts')) : null;
    }
}
