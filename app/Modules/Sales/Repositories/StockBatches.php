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

    /** A split line's money, shared by each part's trade value; the last part takes the rounding. */
    private const MONEY = ['discount_amount', 'value', 'sales_tax', 'withholding_tax', 'total'];

    /**
     * Takes each priced invoice line out of stock batch by batch: the batch on the line first (or the earliest
     * expiry when it has none), then the next earliest. A line that needs more than one batch holds becomes one
     * line per batch, paid units first, then bonus; its money is shared out so the invoice total doesn't change.
     * Lines earlier on the invoice use up a batch first. A batch typed without its expiry gets the one it came in
     * with; a batch not in stock (or a product with no batches) is left as typed. Stock short of every batch stays
     * on the last one.
     *
     * @param  list<array<string, mixed>>  $lines  priced lines (InvoiceRepository::price)
     * @return list<array<string, mixed>>
     */
    public function allocate(array $lines): array
    {
        $stock = $this->inStock(array_values(array_unique(array_map(fn ($l) => (int) $l['product_id'], $lines))));
        $left = [];
        foreach ($stock as $productId => $batches) {
            foreach ($batches as $b) {
                $left[$productId][$b['batch']] = $b['units'];
            }
        }

        $out = [];
        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $batches = $stock[$productId] ?? [];
            $named = trim((string) ($line['batch_number'] ?? ''));
            $first = $named === '' ? ($batches[0] ?? null) : collect($batches)->firstWhere('batch', $named);
            $need = (float) $line['units'] + (float) $line['bonus'];
            if ($first === null || $need <= 0) {
                $out[] = $line;

                continue;
            }

            $order = array_merge([$first], array_values(array_filter($batches, fn ($b) => $b['batch'] !== $first['batch'])));
            $takes = [];
            $remaining = $need;
            foreach ($order as $b) {
                $take = min(max(0.0, $left[$productId][$b['batch']]), $remaining);
                if ($take > 0) {
                    $takes[] = [$b, $take];
                    $remaining -= $take;
                }
                if ($remaining <= 0) {
                    break;
                }
            }
            if ($remaining > 0 && $takes === []) {
                $takes[] = [$first, $remaining];
            } elseif ($remaining > 0) {
                $takes[array_key_last($takes)][1] += $remaining;
            }
            foreach ($takes as [$b, $take]) {
                $left[$productId][$b['batch']] -= $take;
            }

            array_push($out, ...$this->split($line, $takes));
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  list<array{0: array{batch: string, expiry: ?string}, 1: float}>  $takes
     * @return list<array<string, mixed>>
     */
    private function split(array $line, array $takes): array
    {
        $units = (float) $line['units'];
        $worth = fn (float $u, float $b) => $u * (float) $line['rate'] + $b * (float) $line['bonus_price'];
        $whole = $worth($units, (float) $line['bonus']);
        $parts = [];
        $unitsLeft = $units;
        foreach ($takes as [$batch, $take]) {
            $partUnits = min($unitsLeft, $take);
            $unitsLeft -= $partUnits;
            $parts[] = ['batch_number' => $batch['batch'], 'expiry_date' => $batch['expiry'], 'units' => $partUnits, 'bonus' => $take - $partUnits];
        }
        if (count($parts) === 1) {
            return [array_merge($line, $parts[0])];
        }

        $shared = array_fill_keys([...self::MONEY, 'incentive'], 0.0);
        foreach ($parts as $i => &$part) {
            $last = $i === array_key_last($parts);
            $share = $whole > 0 ? $worth($part['units'], $part['bonus']) / $whole : ($part['units'] + $part['bonus']) / ($units + (float) $line['bonus']);
            foreach (self::MONEY as $key) {
                $part[$key] = $last ? round((float) $line[$key] - $shared[$key], 2) : round((float) $line[$key] * $share, 2);
                $shared[$key] += $part[$key];
            }
            $part['incentive'] = $last ? round((float) $line['incentive'] - $shared['incentive'], 2)
                : ($units > 0 ? round((float) $line['incentive'] * $part['units'] / $units, 2) : 0.0);
            $shared['incentive'] += $part['incentive'];
            $part = array_merge($line, $part);
        }
        unset($part);

        return $parts;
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
