<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class CreateDistributorRequest extends FormRequest
{
    use HasOpeningBalance;

    protected ?Permission $permission = Permission::DistributorsCreate;

    public function authorize(): bool
    {
        // A new distributor cannot already be within a restricted list.
        return parent::authorize() && $this->visibleDistributorIds() === null && $this->canSubmitOpening();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'unique:distributors,name'],
            'city' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
        ] + $this->openingRules();
    }
}
