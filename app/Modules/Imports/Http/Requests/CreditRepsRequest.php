<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

/** Crediting confirmed file sales to reps is part of confirming files. */
class CreditRepsRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ImportsConfirm;

    public function rules(): array
    {
        return ['period' => ['required', 'date_format:Y-m']];
    }

    public function period(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $this->validated('period'));
    }
}
