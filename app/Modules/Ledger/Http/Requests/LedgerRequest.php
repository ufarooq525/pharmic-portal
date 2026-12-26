<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;

class LedgerRequest extends FormRequest
{
    protected ?Permission $permission = Permission::LedgerView;

    public function rules(): array
    {
        return [
            'account' => ['nullable', 'string', 'regex:/^[dc]:\d+$/'],
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'in:distributor,customer'],
            'category' => ['nullable', 'string', 'max:500'],
            'area' => ['nullable', 'string', 'max:255'],
            'balance' => ['nullable', 'in:outstanding,advance,settled'],
            'status' => ['nullable', 'in:active,inactive'],
            'sort' => ['nullable', 'in:name,balance,latest'],
            'direction' => ['nullable', 'in:asc,desc'],
            'entry' => ['nullable', Rule::in(array_keys(LedgerRepository::TYPES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
