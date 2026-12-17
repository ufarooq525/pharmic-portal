<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Ledger\Support\Account;
use App\Support\Http\Requests\FormRequest;

class MatchReceiptRequest extends FormRequest
{
    protected ?Permission $permission = Permission::LedgerRecord;

    public function rules(): array
    {
        return self::matchingRules() + ['account' => ['required', 'string', 'regex:/^[dc]:\d+$/']];
    }

    public static function matchingRules(): array
    {
        return [
            'allocation' => ['nullable', 'in:oldest,manual,account'],
            'matches' => ['exclude_unless:allocation,manual', 'nullable', 'array'],
            'matches.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
        ];
    }

    public function account(): Account
    {
        return Account::fromKey($this->validated('account'), $this->visibleDistributorIds()) ?? abort(404);
    }
}
