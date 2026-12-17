<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class AssignProductRepsRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAssign;

    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->canSeeDistributor($this->route('customer')->distributor_id);
    }

    protected function prepareForValidation(): void
    {
        $changes = $this->input('changes');
        if (is_array($changes)) {
            $this->merge(['changes' => array_filter($changes, fn ($value) => $value !== null && $value !== '')]);
        }
    }

    public function rules(): array
    {
        return [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'changes' => ['required', 'array'],
            'changes.*' => ['required', 'regex:/^(default|[1-9][0-9]*)$/'],
        ];
    }

    public function messages(): array
    {
        return ['changes.required' => 'Choose a rep or restore the default for at least one product.'];
    }
}
