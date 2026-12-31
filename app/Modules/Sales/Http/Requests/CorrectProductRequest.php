<?php

namespace App\Modules\Sales\Http\Requests;

use App\Support\Http\Requests\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A product's row on the Inventory page: name and code need the rate permission (the product's
 * catalogue details), starting stock needs the stock permission. Only what the user may change is sent.
 */
class CorrectProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $details = $this->hasAny(['name', 'code']);

        return (! $details || $user->can('products.rates'))
            && (! $this->hasAny(['opening', 'closing']) || $user->can('stock.receive'));
    }

    public function after(): array
    {
        return [function ($validator) {
            if (! $this->hasAny(['name', 'code', 'opening', 'closing'])) {
                $validator->errors()->add('name', 'Nothing to change.');
            }
        }];
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['sometimes', 'required', 'string', 'max:10', Rule::unique('products', 'code')->ignore($this->route('product'))],
            'opening' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999'],
            // A physical count of the closing stock; closing_was is the figure the row showed, so an unchanged count is no change.
            'closing' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999'],
            'closing_was' => ['required_with:closing', 'numeric'],
        ];
    }

    public function attributes(): array
    {
        return ['opening' => 'starting stock', 'closing' => 'counted closing stock'];
    }
}
