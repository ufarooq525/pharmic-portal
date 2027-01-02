<?php

namespace App\Modules\Sales\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Catalog\Rules\ExistingProduct;
use App\Support\Http\Requests\FormRequest;

class DistributorOpeningRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ImportsUpload;

    public function authorize(): bool
    {
        $distributor = $this->route('distributor');

        return parent::authorize() && ! $distributor->is_direct && $this->user()->canSeeDistributor($distributor->id);
    }

    public function rules(): array
    {
        return [
            'period' => ['required', 'date_format:Y-m'],
            'entries' => ['required', 'array'],
            'entries.*.product' => ['required', 'integer', 'distinct', new ExistingProduct('entries.*.product')],
            'entries.*.packs' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
        ];
    }
}
