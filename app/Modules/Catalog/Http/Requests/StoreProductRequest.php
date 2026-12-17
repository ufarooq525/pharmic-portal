<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;

/** A new product with its first prices and taxes, and optionally its starting stock. Same permission as changing prices. */
class StoreProductRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ProductsRates;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('products', 'name')],
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('products', 'code')],
            'effective_from' => ['required', 'date'],
            'exfp_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'retail_price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999'],
            'pack_incentive' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999'],
            'trade_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'cost_price' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'sales_tax_rate' => ['required', 'numeric', 'between:0,100'],
            'withholding_tax_rate' => ['required', 'numeric', 'between:0,100'],
            'incentive_rate' => ['required', 'numeric', 'between:0,100'],
            'bonus_buy' => ['required', 'integer', 'min:0', 'max:1000'],
            'bonus_free' => ['required', 'integer', 'min:0', 'max:1000'],
            'opening' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'There is already a product with this name.',
            'code.unique' => 'Another product already uses this code.',
            'code.regex' => 'Use letters, numbers or a dash for the code, e.g. GYN.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name')), 'code' => mb_strtoupper(trim((string) $this->input('code')))]);
    }
}
