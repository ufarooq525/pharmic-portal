<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;

/** The medical rep of one customer of a file being reviewed, or none. */
class ImportCustomerRepRequest extends FormRequest
{
    protected ?Permission $permission = Permission::CustomersAssign;

    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->canSeeDistributor((int) $this->route('import')->distributor_id);
    }

    public function rules(): array
    {
        return [
            'rep' => ['nullable', 'integer', Rule::exists('medical_reps', 'id')->where('is_active', true)],
        ];
    }

    public function repId(): ?int
    {
        return $this->validated('rep') ? (int) $this->validated('rep') : null;
    }
}
