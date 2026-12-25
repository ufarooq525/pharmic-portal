<?php

namespace App\Modules\Ledger\Actions;

use App\Models\User;
use App\Modules\Ledger\Models\CashChallan;
use App\Modules\Ledger\Repositories\SalesmanCash;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Puts all the salesman's cash collected up to the day, not yet on a challan, on one new challan. */
class MakeCashChallan extends Action
{
    public function __construct(private readonly SalesmanCash $cash) {}

    public function handle(User $salesman, CarbonImmutable $day, User $actor): CashChallan
    {
        MonthLock::assertOpen($day, 'cash challans');

        return $this->transaction(function () use ($salesman, $day, $actor) {
            $ids = $this->cash->loose($salesman, $day)->lockForUpdate()->pluck('p.id');
            if ($ids->isEmpty()) {
                throw new DomainException("{$salesman->name} has no cash collected up to {$day->format('j M Y')} that is not on a challan.");
            }
            $amount = round((float) DB::table('payments')->whereIn('id', $ids)->sum('amount'), 2);
            $prefix = 'CC-'.$day->format('ym').'-';
            $last = CashChallan::where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');
            $challan = CashChallan::create([
                'number' => $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT),
                'collected_by' => $salesman->id, 'challan_date' => $day->toDateString(), 'amount' => $amount, 'created_by' => $actor->id,
            ]);
            DB::table('payments')->whereIn('id', $ids)->update(['cash_challan_id' => $challan->id]);
            $this->log('Made cash challan', "{$challan->number}: {$salesman->name}, ".fmt_rs($amount, 2).' ('.$ids->count().' payments)');

            return $challan;
        });
    }
}
