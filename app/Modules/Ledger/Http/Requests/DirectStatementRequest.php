<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class DirectStatementRequest extends FormRequest
{
    protected ?Permission $permission = Permission::LedgerView;

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'customer' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:150'],
            'rep' => ['nullable', 'integer', 'min:0'],
            'collector' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
