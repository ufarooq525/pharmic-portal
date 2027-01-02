<?php

namespace App\Modules\Imports\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Rules\ExistingProduct;
use App\Support\Http\Requests\FormRequest;

class LinkProductNameRequest extends FormRequest
{
    protected ?Permission $permission = Permission::ImportsUpload;

    /** Used by the web screen and the API alike, so both honour the user's distributor scope. */
    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->canSeeDistributor((int) $this->route('import')->distributor_id);
    }

    public function rules(): array
    {
        // One name (API, older screens) or several at once from the review page's "Link all".
        return [
            'product_name' => ['required_without:links', 'string', 'max:255'],
            'product_id' => ['required_without:links', 'exists:products,id'],
            'links' => ['sometimes', 'array'],
            'links.*.name' => ['required', 'string', 'max:255'],
            'links.*.product_id' => ['nullable', new ExistingProduct('links.*.product_id')],
        ];
    }

    public function messages(): array
    {
        return ['links.*.product_id.exists' => 'Choose a product from the list.'];
    }

    /** @return array<string, Product> name in the file => product, only the names a product was chosen for */
    public function chosen(): array
    {
        if (! $this->has('links')) {
            return [$this->validated('product_name') => $this->product()];
        }

        $picked = collect($this->validated('links'))->filter(fn ($l) => filled($l['product_id'] ?? null));
        $products = Product::whereIn('id', $picked->pluck('product_id'))->get()->keyBy('id');

        return $picked->mapWithKeys(fn ($l) => [$l['name'] => $products[$l['product_id']]])->all();
    }

    public function product(): Product
    {
        return Product::findOrFail($this->validated('product_id'));
    }
}
