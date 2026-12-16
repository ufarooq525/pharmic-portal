<?php

namespace App\Modules\Distribution\Http\Requests;

trait HasOpeningBalance
{
    protected function canSubmitOpening(): bool
    {
        return ! $this->hasAny(['opening_balance', 'opening_direction']) || $this->user()->can('months.openings');
    }

    protected function openingRules(): array
    {
        return [
            'opening_balance' => ['nullable', 'numeric', 'decimal:0,2', 'between:-999999999,999999999'],
            'opening_direction' => ['sometimes', 'in:due,advance'],
        ];
    }

    public function opening(): ?float
    {
        $amount = $this->validated('opening_balance');
        if ($amount === null) {
            return null;
        }

        return $this->validated('opening_direction') === 'advance' ? -abs((float) $amount) : (float) $amount;
    }
}
