<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** The same rep for every ticked customer on the register. */
class AssignRepsToManyRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAssign;

    public function rules(): array
    {
        return [
            'customers' => ['required', 'array', 'min:1', 'max:500'],
            'customers.*' => ['integer', 'exists:customers,id'],
            'rep' => ['required', 'integer', 'exists:medical_reps,id'],
        ];
    }

    public function messages(): array
    {
        return ['customers.required' => 'Tick at least one customer.', 'rep.required' => 'Choose the rep to assign.'];
    }

    public function repId(): int
    {
        return (int) $this->validated('rep');
    }
}
