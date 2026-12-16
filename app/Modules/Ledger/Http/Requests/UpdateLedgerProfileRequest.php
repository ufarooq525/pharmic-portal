<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Ledger\Support\Account;
use App\Support\Http\Requests\FormRequest;

class UpdateLedgerProfileRequest extends FormRequest
{
    protected ?Permission $permission = Permission::LedgerView;

    public function account(): Account
    {
        return $this->resolved ??= Account::fromKey($this->route('key'), $this->user()->visibleDistributorIds()) ?? abort(404);
    }

    private Account $resolved;

    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->can($this->account()->profilePermission())
            && (! $this->has('active') || $this->user()->can($this->account()->statusPermission()));
    }

    public function rules(): array
    {
        return [
            'categories' => ['nullable', 'string', 'max:500'],
            'active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    public function categories(): array
    {
        return collect(explode(',', $this->validated('categories') ?? ''))->map(fn ($label) => trim($label))
            ->filter(fn ($label) => $label !== '')->unique(fn ($label) => mb_strtolower($label))->values()->all();
    }
}
