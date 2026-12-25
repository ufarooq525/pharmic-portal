<?php

namespace App\Modules\Payroll\Actions;

use App\Modules\Access\Models\CompanySetting;
use App\Modules\Payroll\Support\IncentiveBasis;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;

/**
 * Sets (or clears) the first month payroll pays the per-pack incentive. A closed month cannot become the
 * start: its payroll is kept as it was paid. Closed months stay frozen either way.
 */
class SetPackIncentiveStart extends Action
{
    public function handle(?CarbonImmutable $month): void
    {
        if ($month) {
            MonthLock::assertOpen($month->startOfMonth()->toDateString(), 'the per-pack incentive starting in it');
        }
        $this->transaction(function () use ($month) {
            $settings = CompanySetting::query()->first() ?? new CompanySetting;
            $settings->forceFill(['pack_incentive_from' => $month?->startOfMonth()->toDateString()])->save();
        });
        IncentiveBasis::forget();
        $this->log('Changed incentive basis', $month
            ? 'Per-pack incentive paid from '.$month->format('F Y').'. Invoices to distributors name no rep from then.'
            : 'Per-pack start cleared. Payroll pays the invoice incentive % again.');
    }
}
