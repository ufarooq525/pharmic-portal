<?php

namespace App\Modules\Sales\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Catalog\Rules\ExistingProduct;
use App\Support\Http\Requests\FormRequest;

class StoreStockReceiptRequest extends FormRequest
{
    protected ?Permission $permission = Permission::StockReceive;

    public function rules(): array
    {
        return [
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'supplier_account_id' => ['nullable', 'integer', 'exists:supplier_accounts,id'],
            'new_supplier' => ['nullable', 'string', 'max:150', 'unique:supplier_accounts,name', 'prohibits:supplier_account_id'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:2048'],
            'lines' => ['nullable', 'array', 'max:50'],
            'lines.*.product_id' => ['nullable', new ExistingProduct('lines.*.product_id')],
            'lines.*.units' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:50', 'required_with:lines.*.expiry_date'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.*.batch_number.required_with' => 'Enter the batch number for the expiry date.',
            'lines.*.batch_number.*' => 'Enter up to 50 characters for the batch.',
            'lines.*.expiry_date.*' => 'Enter a valid expiry date.',
        ];
    }

    /** @return array{received_on: string, reference: ?string, supplier: ?string, note: ?string} */
    public function receiptDetails(): array
    {
        return $this->safe()->only(['received_on', 'reference', 'supplier', 'note', 'supplier_account_id', 'new_supplier']) + ['reference' => null, 'supplier' => null, 'note' => null];
    }

    /** Rows typed by hand; empty rows are skipped. @return list<array{product_id: int, units: float, unit_cost: ?float, batch_number: ?string, expiry_date: ?string}> */
    public function typedLines(): array
    {
        return collect($this->validated('lines') ?? [])
            ->filter(fn ($l) => ! empty($l['product_id']) && ! empty($l['units']))
            ->map(fn ($l) => ['product_id' => (int) $l['product_id'], 'units' => (float) $l['units'], 'unit_cost' => isset($l['unit_cost']) && $l['unit_cost'] !== '' ? (float) $l['unit_cost'] : null,
                'batch_number' => filled($l['batch_number'] ?? null) ? trim($l['batch_number']) : null, 'expiry_date' => $l['expiry_date'] ?? null])
            ->values()->all();
    }
}
