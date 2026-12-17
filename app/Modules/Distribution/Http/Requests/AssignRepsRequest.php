<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** The customer's default medical rep, or none. */
class AssignRepsRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAssign;

    public function rules(): array
    {
        return [
            'rep' => ['nullable', 'integer', 'exists:medical_reps,id'],
        ];
    }

    public function repId(): ?int
    {
        return $this->validated('rep') ? (int) $this->validated('rep') : null;
    }
}
