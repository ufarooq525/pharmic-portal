<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** A direct customer: name, area, optional code and phone, and the rep (or two, shared 50/50). */
class SaveDirectCustomerRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAdd;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'area' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'rep_1' => ['nullable', 'exists:medical_reps,id'],
            'rep_2' => ['nullable', 'exists:medical_reps,id', 'different:rep_1'],
        ];
    }

    /** @return list<int> */
    public function repIds(): array
    {
        return array_map('intval', array_values(array_filter([$this->validated('rep_1'), $this->validated('rep_2')])));
    }
}
