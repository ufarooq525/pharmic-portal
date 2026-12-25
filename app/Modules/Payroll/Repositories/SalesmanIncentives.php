<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Repositories\ProductSalesmanRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Report only: what salesmen would earn per pack on the same sales as the medical reps' per-pack
 * incentive (direct invoices and confirmed customer-wise files, no bonus packs, held lines left out).
 * The salesman is the one assigned to the customer and product on the sale date, or at month end
 * for a monthly file. The rate is the product's dated "salesman per pack".
 */
class SalesmanIncentives
{
    /** Held for a reason about the sale itself, not about which medical rep gets it. */
    private const REP_ONLY = ['Rep changed during month', 'No recorded rep'];

    public function __construct(private readonly ProductSalesmanRepository $salesmen) {}

    /** @param  Collection  $lines  the month's pack lines (PackPreviewRepository::month()['lines']) */
    public function month(CarbonImmutable $month, Collection $lines): array
    {
        $end = $month->endOfMonth();
        $lines = $lines
            ->filter(fn ($line) => $line['units'] > 0 && ($line['reason'] === null || in_array($line['reason'], self::REP_ONLY, true)));
        $timelines = $lines->isEmpty() ? [] : $this->salesmen->timelines($lines->pluck('customer_id')->unique()->values()->all(), $end);
        $products = $lines->isEmpty() ? collect() : Product::with('rates')->findMany($lines->pluck('product_id')->unique()->all())->keyBy('id');

        $rows = [];
        $unassigned = 0;
        $noRate = 0;
        foreach ($lines as $line) {
            $date = $line['date'] ?? $end->toDateString();
            $salesman = ProductSalesmanRepository::on($timelines[$line['customer_id'].':'.$line['product_id']] ?? [], $date);
            if ($salesman === null) {
                $unassigned += $line['units'];

                continue;
            }
            $rate = $products->get($line['product_id'])?->rateOn(CarbonImmutable::parse($date))?->salesman_per_pack;
            $row = $rows[$salesman] ?? ['id' => $salesman, 'direct' => 0, 'reported' => 0, 'no_rate' => 0, 'amount' => 0.0];
            $row[$line['source'] === 'Direct' ? 'direct' : 'reported'] += $line['units'];
            if ($rate === null) {
                $row['no_rate'] += $line['units'];
                $noRate += $line['units'];
            } else {
                $row['amount'] = round($row['amount'] + $line['units'] * $rate, 2);
            }
            $rows[$salesman] = $row;
        }

        $names = DB::table('users')->whereIn('id', array_keys($rows))->pluck('name', 'id');
        $rows = collect($rows)->map(fn ($row) => $row + ['name' => $names->get($row['id'], 'Unknown')])->sortBy('name')->values();

        return ['rows' => $rows, 'total' => round($rows->sum('amount'), 2), 'unassigned' => $unassigned, 'noRate' => $noRate];
    }
}
