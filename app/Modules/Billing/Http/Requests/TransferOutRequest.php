<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Catalog\Rules\ExistingProduct;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * A transfer out typed in: the date, the product lines (units only, no bonus) and a comment saying why
 * (e.g. "Expired batch 2410"). Blank rows are ignored. "action" is preview (check the figures) or issue.
 */
class TransferOutRequest extends FormRequest
{
    protected ?Permission $permission = Permission::InvoicesTransferOut;

    protected function prepareForValidation(): void
    {
        // Keys are kept (not renumbered), so an error points at the same row the form shows again.
        $lines = collect(array_values((array) $this->input('lines', [])))->filter(fn ($l) => is_array($l) && filled($l['product_id'] ?? null))->all();
        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', new ExistingProduct('lines.*.product_id')],
            'lines.*.units' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'action' => ['nullable', Rule::in(['preview', 'issue'])],
        ];
    }

    public function messages(): array
    {
        return [
            'note.required' => 'Add a comment saying why the stock is transferred out.',
            'lines.required' => 'Add at least one product line.',
            'lines.*.units.gt' => 'Line :position: enter the units transferred out.',
            'lines.*.units.required' => 'Line :position: enter the units transferred out.',
            'issued_on.before_or_equal' => 'The date can’t be in the future.',
        ];
    }

    public function transferDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('issued_on'))->startOfDay();
    }

    /** @return list<array{product_id: int, units: float}> */
    public function lines(): array
    {
        return array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'units' => (float) $l['units']], array_values($this->validated('lines')));
    }

    public function comment(): string
    {
        return trim((string) $this->validated('note'));
    }

    public function previewing(): bool
    {
        return $this->input('action') === 'preview';
    }
}
