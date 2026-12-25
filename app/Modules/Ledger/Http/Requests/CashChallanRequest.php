<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Models\User;
use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;

/** Making a challan: a salesman for their own cash; someone who can remove payments for anyone's. */
class CashChallanRequest extends FormRequest
{
    protected ?Permission $permission = Permission::LedgerRecord;

    public function authorize(): bool
    {
        // No salesman picked is a form error (rules), not a refusal.
        return parent::authorize() && ($this->user()->can('ledger.remove') || blank($this->input('salesman'))
            || (int) $this->input('salesman') === $this->user()->id);
    }

    public function rules(): array
    {
        return [
            'salesman' => ['required', 'integer', 'exists:users,id'],
            'challan_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function salesman(): User
    {
        return User::findOrFail($this->validated('salesman'));
    }

    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('challan_date'));
    }
}
