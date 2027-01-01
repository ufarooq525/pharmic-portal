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
            && (! $this->hasAny(['opening', 'in', 'out', 'closing']) || $user->can('stock.receive'));
    }

    public function after(): array
    {
        return [function ($validator) {
            if (! $this->hasAny(['name', 'code', 'opening', 'in', 'out', 'closing'])) {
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
            // The month's figures, each with the value the row showed (*_was), so an unchanged one is no change.
            'opening_was' => ['sometimes', 'numeric'],
            'in' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999'],
            'in_was' => ['required_with:in', 'numeric'],
            'out' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999'],
            'out_was' => ['required_with:out', 'numeric'],
            // The Owner's reason for changing a closed month without reopening it (ignored for anyone else).
            'closed_reason' => ['nullable', 'string', 'max:200'],
            // A physical count of the closing stock.
            'closing' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999'],
            'closing_was' => ['required_with:closing', 'numeric'],
        ];
    }

    public function attributes(): array
    {
        return ['opening' => 'opening stock', 'in' => 'stock in', 'out' => 'stock out', 'closing' => 'counted closing stock'];
    }
}
