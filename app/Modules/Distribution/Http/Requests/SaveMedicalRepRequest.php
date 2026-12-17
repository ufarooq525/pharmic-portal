<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;

class SaveMedicalRepRequest extends FormRequest
{
    protected ?Permission $permission = Permission::RepsEdit;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'territory' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'employee_code' => ['sometimes', 'nullable', 'string', 'max:40', Rule::unique('medical_reps')->ignore($this->route('rep'))],
            'designation' => ['sometimes', 'nullable', 'string', 'max:80'],
            'joined_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'salary_from' => ['nullable', 'date_format:Y-m'],
            'base_salary' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
