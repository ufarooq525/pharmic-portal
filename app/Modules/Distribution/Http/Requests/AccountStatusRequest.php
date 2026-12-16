<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class AccountStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = match ($this->route()->getName()) {
            'customers.status' => Permission::CustomersDelete,
            'distributors.status' => Permission::DistributorsDelete,
            'reps.status' => Permission::RepsEdit,
        };

        return $this->user()->hasPermission($permission);
    }

    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
