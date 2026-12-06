<?php

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Models\ClosedMonth;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;

/** Closes a month: its sales, stock, invoices, payments and payroll are locked until it is reopened. */
class CloseMonth extends Action
{
    public function __construct(private readonly PayrollRepository $payroll) {}

    public function handle(CarbonImmutable $period, User $user, ?string $note = null): ClosedMonth
    {
        $period = $period->startOfMonth();
        if (MonthLock::isClosed($period)) {
            throw new DomainException("{$period->format('F Y')} is already closed.");
        }
        if ($period->isAfter(now()->startOfMonth())) {
            throw new DomainException('A month that hasn’t started yet can’t be closed.');
        }

        $month = ClosedMonth::create(['period' => $period->toDateString(), 'closed_by' => $user->id, 'closed_at' => now(), 'note' => $note,
            'payroll' => $this->payroll->snapshot($period)]);
        MonthLock::forget();
        $this->log('Closed month', $period->format('F Y').($note ? ": {$note}" : ''));

        return $month;
    }
}
