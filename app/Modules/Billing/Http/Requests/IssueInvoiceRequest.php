<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Access\Enums\Permission;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Support\Account;
use App\Modules\Payroll\Support\IncentiveBasis;
use App\Support\Company;
use App\Support\Http\Requests\FormRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * An invoice or return invoice typed in: who ("d:5" a distributor, "c:42" a direct customer), the date,
 * the medical rep it counts for (an id, or "none"), and the product lines. Blank rows are ignored. "action" is preview (check the figures) or issue.
 */
class IssueInvoiceRequest extends FormRequest
{
    protected ?Permission $permission = Permission::InvoicesIssue;

    public function authorize(): bool
    {
        return parent::authorize() && (! $this->filled('corrects') || $this->user()->can('invoices.cancel'));
    }

    protected function prepareForValidation(): void
    {
        // Blank rows are dropped (keys kept, so an error points at the row the form shows again); an empty Units box means 0 (the "enter units or bonus" check below
        // then speaks for the line, instead of a technical "lines.0.units is required").
        $lines = collect(array_values((array) $this->input('lines', [])))->filter(fn ($l) => is_array($l) && filled($l['product_id'] ?? null))
            ->map(fn ($l) => ['units' => filled($l['units'] ?? null) ? $l['units'] : 0] + $l)->all();
        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'account' => ['required', 'regex:/^[dc]:\d+$/'],
            'kind' => ['required', Rule::in(array_map(fn ($k) => $k->value, InvoiceKind::issuable()))],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'medical_rep' => ['nullable', 'regex:/^(auto|none|\d+)$/'],
            'corrects' => ['nullable', 'integer', 'min:1'],
            'correction_reason' => [Rule::requiredIf($this->filled('corrects') && ! $this->previewing()), 'nullable', 'string', 'max:255'],
            'discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'warranty' => ['nullable', 'boolean'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:50'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'lines.*.units' => ['numeric', 'min:0', 'max:1000000'],
            'lines.*.bonus' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.trade_price' => ['prohibited'],
            'lines.*.bonus_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:10000000'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'action' => ['nullable', Rule::in(['preview', 'issue'])],
        ];
    }

    public function messages(): array
    {
        return [
            'account.required' => 'Choose who the invoice is for.',
            'lines.required' => 'Add at least one product line.',
            'issued_on.before_or_equal' => 'The invoice date can’t be in the future.',
            // Line messages in plain words, numbered like the form (:position is the line number).
            'lines.*.product_id.exists' => 'Line :position: choose a product from the list.',
            'lines.*.batch_number.*' => 'Line :position: enter up to 50 characters for the batch.',
            'lines.*.expiry_date.*' => 'Line :position: enter a valid expiry date.',
            'lines.*.units.numeric' => 'Line :position: units must be a number.',
            'lines.*.units.min' => 'Line :position: units can’t be below 0.',
            'lines.*.units.max' => 'Line :position: that is too many units.',
            'lines.*.bonus.numeric' => 'Line :position: bonus must be a number.',
            'lines.*.bonus.min' => 'Line :position: bonus can’t be below 0.',
            'lines.*.bonus.max' => 'Line :position: that is too much bonus.',
            'lines.*.bonus_price.decimal' => 'Line :position: enter a bonus price with up to two decimal places.',
            'lines.*.bonus_price.numeric' => 'Line :position: the bonus price must be a number.',
            'lines.*.bonus_price.min' => 'Line :position: the bonus price can’t be below 0.',
            'lines.*.discount_percent.*' => 'Line :position: enter a discount from 0 to 100 with up to two decimal places.',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ($this->input('lines', []) as $i => $line) {
                if ($validator->errors()->has("lines.$i.units") || $validator->errors()->has("lines.$i.bonus")) {
                    continue; // already told about this line
                }
                if ((float) ($line['units'] ?? 0) + (float) ($line['bonus'] ?? 0) <= 0) {
                    $validator->errors()->add("lines.$i.units", 'Line '.($i + 1).': enter units or bonus.');
                }
            }
            if ($this->filled('corrects') && $this->input('kind') !== 'invoice') {
                $validator->errors()->add('kind', 'Correct a sale using a replacement invoice.');
            }
            if ($this->boolean('warranty') && ($this->input('kind') !== 'invoice' || blank(Company::get()->warrantyText))) {
                $validator->errors()->add('warranty', 'Warranty requires saved wording and a sales invoice.');
            }
            $rep = $this->input('medical_rep');
            if ($rep === 'auto' && ! str_starts_with((string) $this->string('account'), 'c:')) {
                $validator->errors()->add('medical_rep', 'Product assignments are for direct customers.');
            }
            if (is_numeric($rep) && ! MedicalRep::whereKey((int) $rep)->where('is_active', true)->exists()) {
                $validator->errors()->add('medical_rep', 'Choose an active medical rep.');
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

    /**
     * Reference, note and the medical rep. The rep is left out when not given (a direct customer then
     * gets their own rep); "none" means the invoice earns no one incentive.
     *
     * @return array{discount_percent: float, warranty: bool, reference: ?string, note: ?string, medical_rep_id?: ?int}
     */
    public function details(): array
    {
        $rep = $this->validated('medical_rep');
        // From the per-pack start month an invoice to a distributor names no rep, whatever the form sent.
        if (str_starts_with((string) $this->validated('account'), 'd:') && IncentiveBasis::perPack(CarbonImmutable::parse($this->validated('issued_on')))) {
            $rep = 'none';
        }

        return ['discount_percent' => (float) $this->validated('discount_percent'), 'warranty' => $this->boolean('warranty'), 'reference' => $this->validated('reference'), 'note' => $this->validated('note')]
            + (filled($rep) && $rep !== 'auto' ? ['medical_rep_id' => $rep === 'none' ? null : (int) $rep] : []);
    }

    public function kind(): InvoiceKind
    {
        return InvoiceKind::issuableFrom($this->validated('kind'));
    }

    public function invoiceDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('issued_on'))->startOfDay();
    }

    /** @return list<array{product_id: int, units: float, bonus: ?float, bonus_price: float}> */
    public function lines(): array
    {
        return array_map(fn ($l) => [
            'product_id' => (int) $l['product_id'], 'units' => (float) $l['units'],
            'batch_number' => $l['batch_number'] ?? null, 'expiry_date' => $l['expiry_date'] ?? null,
            'bonus' => isset($l['bonus']) && $l['bonus'] !== '' ? (float) $l['bonus'] : null,
            'bonus_price' => isset($l['bonus_price']) && $l['bonus_price'] !== '' ? (float) $l['bonus_price'] : 0.0,
            // Blank uses the invoice's TP discount %.
            'discount_percent' => isset($l['discount_percent']) && $l['discount_percent'] !== '' ? (float) $l['discount_percent'] : null,
        ], array_values($this->validated('lines')));
    }

    public function previewing(): bool
    {
        return $this->input('action') === 'preview';
    }
}
