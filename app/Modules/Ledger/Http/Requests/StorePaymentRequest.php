<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Ledger\Enums\PaymentMethod;
use App\Modules\Ledger\Support\Account;
use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;

/** Money received from an account: a distributor ("d:5") or a direct customer ("c:42"). */
class StorePaymentRequest extends FormRequest
{
    protected ?Permission $permission = Permission::LedgerRecord;

    public function authorize(): bool
    {
        return parent::authorize() && $this->account() !== null;
    }

    public function rules(): array
    {
        return [
            'account' => ['required', 'regex:/^[dc]:\d+$/'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function account(): ?Account
    {
        return Account::fromKey($this->input('account'), $this->user()?->visibleDistributorIds());
    }

    /** @return array{paid_on: string, amount: float, method: string, reference: ?string, note: ?string} */
    public function payment(): array
    {
        return $this->safe()->except('account');
    }
}
