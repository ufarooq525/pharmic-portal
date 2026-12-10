<?php

namespace App\Modules\Sales\Actions;

use App\Modules\Sales\Models\ClosedMonth;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;

/** Reopens a closed month so its figures can be changed again. The reason is kept in the activity log. */
class ReopenMonth extends Action
{
    public function handle(CarbonImmutable $period, string $reason): void
    {
        $deleted = ClosedMonth::whereDate('period', $period->startOfMonth())->delete();
        if (! $deleted) {
            throw new DomainException("{$period->format('F Y')} is not closed.");
        }

        MonthLock::forget();
        $this->log('Reopened month', "{$period->format('F Y')}: {$reason}");
    }
}
