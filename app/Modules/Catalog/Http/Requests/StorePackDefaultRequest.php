<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class StorePackDefaultRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ProductsRates;

    public function rules(): array
    {
        return [
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999'],
        ];
    }
}
