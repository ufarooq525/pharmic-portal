<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** The same rep (or pair of reps) for every ticked customer on the register. */
class AssignRepsToManyRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAssign;

    public function rules(): array
    {
        return [
            'customers' => ['required', 'array', 'min:1', 'max:500'],
            'customers.*' => ['integer', 'exists:customers,id'],
            'rep_1' => ['required', 'exists:medical_reps,id'],
            'rep_2' => ['nullable', 'exists:medical_reps,id', 'different:rep_1'],
        ];
    }

    public function messages(): array
    {
        return ['customers.required' => 'Tick at least one customer.', 'rep_1.required' => 'Choose the rep to assign.'];
    }

    /** @return list<int> */
    public function repIds(): array
    {
        return array_map('intval', array_values(array_filter([$this->validated('rep_1'), $this->validated('rep_2')])));
    }
}
