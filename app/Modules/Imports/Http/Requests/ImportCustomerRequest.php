<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** A customer's name, code and area as they should have been read. */
class ImportCustomerRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ImportsUpload;

    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->canSeeDistributor((int) $this->route('import')->distributor_id);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'area' => ['nullable', 'string', 'max:255'],
        ];
    }
}
