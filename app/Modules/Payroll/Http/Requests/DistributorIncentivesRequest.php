<?php

namespace App\Modules\Payroll\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class DistributorIncentivesRequest extends FormRequest
{
    protected ?Permission $permission = Permission::PayrollView;

    public function rules(): array
    {
        $id = ['nullable', 'integer', 'min:1'];

        return [
            'distributor' => $id, 'rep' => ['nullable', 'integer', 'min:0'], 'product' => $id, 'customer' => $id,
            'review' => ['nullable', 'boolean'],
        ];
    }
}
