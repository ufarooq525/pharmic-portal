<?php

namespace App\Modules\Imports\Actions;

use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A file confirmed before its customers had a rep keeps "no rep" on every line. This credits those lines to the
 * rep each customer has now, by the same rule as confirming (product rep first, then the customer's rep).
 * Lines already credited, held for review, or from before rep crediting existed are left as they are.
 * Units, values, bonus and stock do not change.
 */
class CreditFileSalesToCurrentReps extends Action
{
    public function __construct(private readonly ProductRepRepository $assignments) {}

    /**
     * @param  ?array<int>  $distributorIds  the distributors the user may see (null = all)
     * @return array{credited: int, still: int} lines credited now, and lines whose customer still has no rep
     */
    public function handle(CarbonImmutable $period, ?array $distributorIds): array
    {
        $period = $period->startOfMonth();
        MonthLock::assertOpen($period, 'its file sales');

        return $this->transaction(function () use ($period, $distributorIds) {
            $lines = self::unassigned($period, $distributorIds)->lockForUpdate()->get(['sl.id', 'sl.customer_id', 'sl.product_id']);
            if ($lines->isEmpty()) {
                return ['credited' => 0, 'still' => 0];
            }
            $credits = $this->assignments->monthly($lines->pluck('customer_id')->unique()->values()->all(), $period);
            $byCredit = [];
            foreach ($lines as $line) {
                $credit = $credits[$line->customer_id][$line->product_id] ?? $credits[$line->customer_id]['default'];
                // Only a rep to credit counts. A change of rep during the month stays for review on Rep payroll.
                if ($credit['credited_rep_id'] !== null) {
                    $byCredit[$credit['credited_rep_id'].'|'.$credit['rep_source']][] = $line->id;
                }
            }
            $credited = 0;
            foreach ($byCredit as $key => $ids) {
                [$rep, $source] = explode('|', $key);
                $credited += DB::table('sale_lines')->whereIn('id', $ids)->where('rep_source', 'unassigned')
                    ->update(['credited_rep_id' => (int) $rep, 'rep_source' => $source, 'updated_at' => now()]);
            }
            if ($credited) {
                $this->log('Credited file sales to current reps', $period->format('F Y').': '.$credited.' '.str('line')->plural($credited));
            }

            return ['credited' => $credited, 'still' => $lines->count() - $credited];
        });
    }

    /** Confirmed distributor-file lines of the month that were saved with no rep. */
    public static function unassigned(CarbonImmutable $period, ?array $distributorIds)
    {
        return DB::table('sale_lines as sl')->join('imports as f', 'f.id', '=', 'sl.import_id')
            ->where('f.status', ImportStatus::Confirmed->value)->whereNull('sl.invoice_id')
            ->whereDate('sl.period', $period->startOfMonth())->where('sl.rep_source', 'unassigned')
            ->when($distributorIds !== null, fn ($q) => $q->whereIn('sl.distributor_id', $distributorIds));
    }
}
