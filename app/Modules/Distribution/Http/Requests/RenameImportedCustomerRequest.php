<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class RenameImportedCustomerRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ImportsUpload;

    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return parent::authorize() && $this->user()->can('customers.view')
            && $this->user()->canSeeDistributor($customer->distributor_id)
            && ! $customer->distributor->is_direct;
    }

    public function rules(): array
    {
        return ['display_name' => ['required', 'string', 'max:255']];
    }
}
