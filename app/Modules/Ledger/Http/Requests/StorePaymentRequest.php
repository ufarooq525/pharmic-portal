<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Ledger\Enums\PaymentMethod;
use App\Modules\Ledger\Enums\PaymentType;
use App\Modules\Ledger\Support\Account;
use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;

/** Money received from an account: a distributor ("d:5") or a direct customer ("c:42"). */
class StorePaymentRequest extends FormRequest
{
    protected ?Permission $permission = Permission::LedgerRecord;

    public function rules(): array
    {
        return MatchReceiptRequest::matchingRules() + [
            'account' => ['required', 'regex:/^[dc]:\d+$/'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'type' => ['nullable', Rule::enum(PaymentType::class)],
            // How it was paid: needed for a payment, not for a claim.
            'method' => ['nullable', 'required_unless:type,discount_claim,bonus_claim', Rule::enum(PaymentMethod::class)],
            'collected_by' => ['exclude_if:type,discount_claim,bonus_claim', 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** An account the user can't see is treated like no account chosen. */
    public function after(): array
    {
        return [function ($validator) {
            if (! $validator->errors()->has('account') && $this->account() === null) {
                $validator->errors()->add('account', 'Choose which distributor or customer paid.');
            }
        }];
    }

    public function account(): ?Account
    {
        return Account::fromKey($this->input('account'), $this->user()?->visibleDistributorIds());
    }

    /** @return array{paid_on: string, amount: float, type: string, method: ?string, collected_by?: ?int, reference: ?string, note: ?string} */
    public function payment(): array
    {
        $type = $this->validated('type') ?: PaymentType::Payment->value;

        return ['type' => $type, 'method' => $type === PaymentType::Payment->value ? $this->validated('method') : null]
            + $this->safe()->except(['account', 'type', 'method', 'allocation', 'matches']);
    }
}
