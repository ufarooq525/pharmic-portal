<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class AccountStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->routeIs('customers.status') ? Permission::CustomersDelete : Permission::DistributorsDelete;

        return $this->user()->hasPermission($permission);
    }

    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
