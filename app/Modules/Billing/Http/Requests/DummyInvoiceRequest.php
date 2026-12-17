<?php

namespace App\Modules\Billing\Http\Requests;

class DummyInvoiceRequest extends IssueInvoiceRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['required', 'in:dummy'],
            'corrects' => ['prohibited'],
            'correction_reason' => ['prohibited'],
            'medical_rep' => ['prohibited'],
            'warranty' => ['prohibited'],
            'lines.*.trade_price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,10000000'],
        ] + parent::rules();
    }

    public function messages(): array
    {
        return ['lines.*.trade_price.decimal' => 'Line :position: enter a trade price with up to two decimal places.'] + parent::messages();
    }

    public function lines(): array
    {
        $lines = parent::lines();
        foreach (array_values($this->validated('lines')) as $index => $line) {
            if (filled($line['trade_price'] ?? null)) {
                $lines[$index]['dummy_price'] = (float) $line['trade_price'];
            }
        }

        return $lines;
    }
}
