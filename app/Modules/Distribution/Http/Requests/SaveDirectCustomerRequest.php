<?php

namespace App\Modules\Distribution\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Distribution\Models\Distributor;
use App\Support\Http\Requests\FormRequest;

/** A direct customer: name, area, optional code and phone, and its medical rep. */
class SaveDirectCustomerRequest extends FormRequest
{
    use HasOpeningBalance;

    protected ?Permission $permission = Permission::CustomersAdd;

    public function authorize(): bool
    {
        return parent::authorize() && $this->canSubmitOpening()
            && $this->user()->canSeeDistributor(Distributor::direct()->id);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'area' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'rep' => ['nullable', 'integer', 'exists:medical_reps,id'],
        ] + $this->openingRules();
    }

    public function repId(): ?int
    {
        return $this->validated('rep') ? (int) $this->validated('rep') : null;
    }
}
