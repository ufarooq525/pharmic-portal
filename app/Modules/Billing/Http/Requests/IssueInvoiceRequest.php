<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Ledger\Support\Account;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * An invoice or return invoice typed in: who ("d:5" a distributor, "c:42" a direct customer), the date,
 * and the product lines. Blank rows are ignored. "action" is preview (check the figures) or issue.
 */
class IssueInvoiceRequest extends FormRequest
{
    protected ?Permission $permission = Permission::InvoicesIssue;

    protected function prepareForValidation(): void
    {
        $lines = collect($this->input('lines', []))->filter(fn ($l) => is_array($l) && filled($l['product_id'] ?? null))->values()->all();
        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'account' => ['required', 'regex:/^[dc]:\d+$/'],
            'kind' => ['required', Rule::in(array_map(fn ($k) => $k->value, InvoiceKind::issuable()))],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.units' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.bonus' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'action' => ['nullable', Rule::in(['preview', 'issue'])],
        ];
    }

    public function messages(): array
    {
        return [
            'account.required' => 'Choose who the invoice is for.',
            'lines.required' => 'Add at least one product line.',
            'issued_on.before_or_equal' => 'The invoice date can’t be in the future.',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ($this->input('lines', []) as $i => $line) {
                if ((float) ($line['units'] ?? 0) + (float) ($line['bonus'] ?? 0) <= 0) {
                    $validator->errors()->add("lines.$i.units", 'Line '.($i + 1).': enter units or bonus.');
                }
            }
            if (! $validator->errors()->has('account') && $this->account() === null) {
                $validator->errors()->add('account', 'Choose who the invoice is for.');
            }
        }];
    }

    public function account(): ?Account
    {
        return Account::fromKey($this->input('account'), $this->visibleDistributorIds());
    }

    public function kind(): InvoiceKind
    {
        return InvoiceKind::issuableFrom($this->validated('kind'));
    }

    public function invoiceDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('issued_on'))->startOfDay();
    }

    /** @return list<array{product_id: int, units: float, bonus: ?float}> */
    public function lines(): array
    {
        return array_map(fn ($l) => ['product_id' => (int) $l['product_id'], 'units' => (float) $l['units'], 'bonus' => isset($l['bonus']) && $l['bonus'] !== '' ? (float) $l['bonus'] : null], $this->validated('lines'));
    }

    public function previewing(): bool
    {
        return $this->input('action') === 'preview';
    }
}
