<?php

namespace App\Modules\Sales\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Stock left in each batch: what came in on a batch less what went out of it. One grouped query.
 * Stock with no batch (starting stock, older movements, transfers out) is the product's total less its batches.
 */
class StockBatches
{
    /** A batch expiring within this many months is flagged on the stock card. */
    public const SOON_MONTHS = 3;

    /**
     * Batches with stock left, earliest expiry first (no expiry last).
     *
     * @param  list<int>|null  $productIds  null for every product
     * @return array<int, list<array{batch: string, expiry: ?string, units: float}>> keyed by product id
     */
    public function inStock(?array $productIds = null): array
    {
        return DB::table('stock_movements')
            ->whereNotNull('batch_number')
            ->when($productIds !== null, fn ($q) => $q->whereIn('product_id', $productIds))
            ->groupBy('product_id', 'batch_number')
            ->havingRaw('SUM(units) > 0')
            ->get(['product_id', 'batch_number', DB::raw('MIN(expiry_date) as expiry'), DB::raw('SUM(units) as units')])
            ->sortBy(fn ($b) => [$b->expiry === null ? 1 : 0, (string) $b->expiry, $b->batch_number])
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->map(fn ($b) => ['batch' => $b->batch_number, 'expiry' => $b->expiry, 'units' => (float) $b->units])->values()->all())
            ->all();
    }

    /**
     * Lines with no batch take their product's earliest-expiry batch in stock (left blank when it has none);
     * a batch typed without its expiry gets the expiry it came in with.
     *
     * @template T of array{product_id: int}
     *
     * @param  list<T>  $lines
     * @return list<T>
     */
    public function fillEarliest(array $lines): array
    {
        $missing = array_values(array_unique(array_map(fn ($l) => (int) $l['product_id'],
            array_filter($lines, fn ($l) => blank($l['batch_number'] ?? null) || blank($l['expiry_date'] ?? null)))));
        if ($missing === []) {
            return $lines;
        }
        $batches = $this->inStock($missing);

        return array_map(function ($line) use ($batches) {
            $own = $batches[(int) $line['product_id']] ?? [];
            if (blank($line['batch_number'] ?? null)) {
                if ($own) {
                    $line['batch_number'] = $own[0]['batch'];
                    $line['expiry_date'] = $own[0]['expiry'];
                }
            } elseif (blank($line['expiry_date'] ?? null)) {
                $line['expiry_date'] = collect($own)->firstWhere('batch', trim($line['batch_number']))['expiry'] ?? null;
            }

            return $line;
        }, $lines);
    }

    /**
     * One product's stock now: its batches with stock, and the stock with no batch (total less the batches).
     *
     * @return array{batches: list<array{batch: string, expiry: ?string, units: float}>, unbatched: float}
     */
    public function forProduct(int $productId): array
    {
        $batches = $this->inStock([$productId])[$productId] ?? [];
        $total = (float) DB::table('stock_movements')->where('product_id', $productId)->sum('units');

        return ['batches' => $batches, 'unbatched' => round($total - array_sum(array_column($batches, 'units')), 2)];
    }

    /** "expired", "soon" (within SOON_MONTHS) or null, as of today. */
    public static function status(?string $expiry): ?string
    {
        if ($expiry === null) {
            return null;
        }
        $date = CarbonImmutable::parse($expiry);

        return match (true) {
            $date->lt(today()) => 'expired',
            $date->lte(today()->addMonths(self::SOON_MONTHS)) => 'soon',
            default => null,
        };
    }
}
