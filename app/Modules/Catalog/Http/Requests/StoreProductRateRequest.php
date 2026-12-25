<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

class StoreProductRateRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ProductsRates;

    public function rules(): array
    {
        return [
            'effective_from' => ['required', 'date'],
            'exfp_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'retail_price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999'],
            'pack_incentive' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999'],
            'salesman_per_pack' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999'],
            'trade_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'cost_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'sales_tax_rate' => ['required', 'numeric', 'between:0,100'],
            'withholding_tax_rate' => ['required', 'numeric', 'between:0,100'],
            'incentive_rate' => ['required', 'numeric', 'between:0,100'],
            'bonus_buy' => ['required', 'integer', 'min:0', 'max:1000'],
            'bonus_free' => ['required', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
