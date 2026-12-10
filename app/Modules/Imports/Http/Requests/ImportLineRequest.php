<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Support\Http\Requests\FormRequest;

/** A corrected or added line: the product it is, and its units, bonus and value. */
class ImportLineRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ImportsUpload;

    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->canSeeDistributor((int) $this->route('import')->distributor_id);
    }

    public function rules(): array
    {
        return [
            // The All lines tab picks the customer; the customer's own view has it in the address.
            'customer' => [$this->route('index') === null && $this->isMethod('post') ? 'required' : 'prohibited', 'integer', 'min:0'],
            'product_id' => ['required', 'exists:products,id'],
            'units' => ['required', 'numeric', 'between:-999999,999999'],
            'bonus' => ['nullable', 'numeric', 'between:-999999,999999'],
            // Empty: worked out from the month's trade price, as for files that print no value.
            'value' => ['nullable', 'numeric', 'between:-99999999,99999999'],
        ];
    }

    public function attributes(): array
    {
        return ['product_id' => 'product'];
    }

    /** @return array{product_id: int, units: float, bonus: ?float, value: ?float} */
    public function line(): array
    {
        $v = $this->validated();

        return ['product_id' => (int) $v['product_id'], 'units' => (float) $v['units'],
            'bonus' => isset($v['bonus']) ? (float) $v['bonus'] : null, 'value' => isset($v['value']) ? (float) $v['value'] : null];
    }
}
