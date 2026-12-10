<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** API form: the customer's one medical rep, or null for none. */
class AssignRepsApiRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAssign;

    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->canSeeDistributor((int) $this->route('customer')->distributor_id);
    }

    public function rules(): array
    {
        return [
            'medical_rep_id' => ['present', 'nullable', 'integer', 'exists:medical_reps,id'],
        ];
    }

    public function repId(): ?int
    {
        return $this->validated('medical_rep_id') ? (int) $this->validated('medical_rep_id') : null;
    }
}
