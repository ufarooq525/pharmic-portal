<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\ProductAlias;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A distributor's physical packs. Never post these figures to company stock or the ledger. */
class DistributorStockRepository
{
    public function __construct(private readonly InvoiceLineRepository $invoices) {}

    public function month(Distributor $distributor, CarbonImmutable $period): array
    {
        return $this->months(collect([$distributor]), $period)[$distributor->id];
    }

    /**
     * Several distributors at once, keyed by distributor id: the same figures as month() for each,
     * read in one set of queries rather than one per distributor.
     *
     * @param  Collection<int, Distributor>  $distributors
     */
    public function months(Collection $distributors, CarbonImmutable $period): array
    {
        $ids = $distributors->pluck('id')->all();
        if (! $ids) {
            return [];
        }
        $products = Product::orderBy('name')->pluck('name', 'id');
        $allFiles = Import::whereIn('distributor_id', $ids)->where('status', ImportStatus::Confirmed)
            ->where('period', '<', $period->addMonth()->toDateString())
            ->get(['id', 'distributor_id', 'period', 'stock_report', 'stock_report_checks'])->groupBy('distributor_id');
        // No continuity through a missing file. Only use movements in each distributor's unbroken sequence.
        $starts = $sequences = [];
        foreach ($ids as $id) {
            $files = $allFiles->get($id, collect())->keyBy(fn ($f) => $f->period->format('Y-m'));
            $start = $period;
            while ($files->has($start->subMonth()->format('Y-m'))) {
                $start = $start->subMonth();
            }
            $starts[$id] = $start;
            $sequences[$id] = $files->filter(fn ($f) => $f->period->gte($start));
        }
        $first = collect($starts)->min();
        $used = collect($sequences)->flatten(1);
        $openings = DB::table('distributor_openings')->whereIn('distributor_id', $ids)
            ->whereBetween('period', [$first->toDateString(), $period->toDateString()])->get()
            ->groupBy(['distributor_id', fn ($r) => substr($r->period, 0, 7)]);
        $deliveries = $this->invoices->sold($first, $period, ['scope' => $ids])
            ->whereNull('i.customer_id')->groupBy('i.distributor_id', 'i.period', 'il.product_id')
            ->selectRaw('i.distributor_id, i.period, il.product_id, SUM(il.units + COALESCE(il.bonus, 0)) as packs')->get()
            ->groupBy(['distributor_id', fn ($r) => substr($r->period, 0, 7)]);
        $sales = DB::table('sale_lines')->whereIn('import_id', $used->pluck('id'))->whereNull('invoice_id')
            ->groupBy('import_id', 'product_id')->selectRaw('import_id, product_id, SUM(units + COALESCE(bonus_units, 0)) as packs')
            ->get()->groupBy('import_id');
        $aliases = ProductAlias::whereIn('distributor_id', $ids)->get(['distributor_id', 'name_in_file', 'code_in_file', 'product_id'])->groupBy('distributor_id');
        $matches = DB::table('import_rows')->whereIn('import_id', $used->filter(fn ($f) => $f->stock_report !== null)->pluck('id'))
            ->whereNotNull('product_id')->distinct()->get(['import_id', 'product_name', 'product_id'])->groupBy('import_id');

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = $this->compute($products, $starts[$id], $period, $sequences[$id], $openings->get($id, collect()),
                $deliveries->get($id, collect()), $sales, $aliases->get($id, collect()), $matches);
        }

        return $result;
    }

    /**
     * Packs held by the distributors at the end of the month, by product: each distributor's reported closing
     * where a verified stock report gives one, otherwise its expected closing. A distributor with neither is
     * counted as unknown, never as zero. For display beside company stock only.
     *
     * @param  Collection<int, Distributor>  $distributors
     * @return array{products: array<int, array{packs: float, reported: int, expected: int, unknown: int}>, distributors: int,
     *     breakdown: array<int, array<int, array{name: string, packs: ?float, source: string, missing: ?string}>>}
     */
    public function totals(Collection $distributors, CarbonImmutable $period): array
    {
        $products = $breakdown = [];
        $names = $distributors->pluck('name', 'id');
        foreach ($this->months($distributors, $period) as $distributorId => $month) {
            foreach ($month['rows'] as $id => $row) {
                $products[$id] ??= ['packs' => 0.0, 'reported' => 0, 'expected' => 0, 'unknown' => 0];
                $packs = $row['actual'] ?? $row['closing'];
                $products[$id]['packs'] += $packs ?? 0;
                $source = match (true) {
                    $row['actual'] !== null => 'reported',
                    $row['closing'] !== null => 'expected',
                    default => 'unknown',
                };
                $products[$id][$source]++;
                $breakdown[$id][$distributorId] = [
                    'name' => $names[$distributorId],
                    'packs' => $packs,
                    'source' => $source,
                    'missing' => $packs !== null ? null : ($month['file'] ? 'Opening needed' : 'No confirmed file'),
                ];
            }
        }

        return ['products' => $products, 'distributors' => $distributors->count(), 'breakdown' => $breakdown];
    }

    private function compute(Collection $products, CarbonImmutable $start, CarbonImmutable $period, Collection $files, Collection $openings,
        Collection $deliveries, Collection $sales, Collection $aliases, Collection $allMatches): array
    {
        $normalize = fn ($name) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($name));
        $names = $codes = [];
        foreach ($aliases as $alias) {
            $names[$normalize($alias->name_in_file)][$alias->product_id] = true;
            if ($alias->code_in_file) {
                $codes[$alias->code_in_file][$alias->product_id] = true;
            }
        }
        $fileNames = [];
        foreach ($files->whereNotNull('stock_report') as $f) {
            foreach ($allMatches->get($f->id, collect()) as $match) {
                $fileNames[$match->import_id][$normalize($match->product_name)][$match->product_id] = true;
            }
        }

        $carry = [];
        for ($date = $start; $date->lte($period); $date = $date->addMonth()) {
            $key = $date->format('Y-m');
            $file = $files->get($key);
            $manual = $openings->get($key, collect())->pluck('packs', 'product_id');
            $received = $deliveries->get($key, collect())->groupBy('product_id');
            $out = $sales->get($file?->id, collect())->pluck('packs', 'product_id');
            $warnings = $report = $rows = [];
            if ($file?->hasStockReport()) {
                if (! $this->verified($file)) {
                    $warnings[] = 'Stock report skipped. Check its dates, distributor and totals.';
                } else {
                    foreach ($file->stock_report['items'] as $item) {
                        $name = $normalize($item['name']);
                        $ids = ($fileNames[$file->id][$name] ?? $names[$name] ?? []) + ($codes[$item['code'] ?? ''] ?? []);
                        if (count($ids) !== 1 || ! is_numeric($item['opening_units'] ?? null) || ! is_numeric($item['closing_units'] ?? null)) {
                            $warnings[] = 'Check stock report row for '.$item['name'];

                            continue;
                        }
                        $id = array_key_first($ids);
                        foreach (['opening_units', 'closing_units'] as $field) {
                            $report[$id][$field] = ($report[$id][$field] ?? 0) + $item[$field];
                        }
                    }
                }
            }
            foreach ($products as $id => $name) {
                $override = $manual->get($id);
                $reported = $report[$id]['opening_units'] ?? null;
                $previous = $carry[$id] ?? null;
                $opening = $override ?? $reported ?? $previous;
                $source = match (true) {
                    $override !== null => 'Manual count',
                    $reported !== null => 'Stock report',
                    $previous !== null => 'Carried forward',
                    default => 'Opening needed',
                };
                $incoming = $received->get($id, collect())->sum('packs');
                $sold = $file ? (float) $out->get($id, 0) : null;
                $closing = $opening !== null && $sold !== null ? round($opening + $incoming - $sold, 2) : null;
                $actual = $report[$id]['closing_units'] ?? null;
                $gap = $actual !== null && $closing !== null ? round($actual - $closing, 2) : null;
                $changed = ($previous !== null && round($previous - $opening, 2) != 0)
                    || ($reported !== null && round($reported - $opening, 2) != 0);
                $rows[$id] = compact('name', 'override', 'opening', 'source', 'incoming', 'sold', 'closing', 'actual', 'gap', 'changed', 'previous', 'reported');
                $carry[$id] = $closing;
            }
        }

        return compact('rows', 'file', 'warnings');
    }

    private function verified(Import $file): bool
    {
        $checks = collect($file->stock_report_checks)->pluck('ok', 'key');
        foreach (['ssr_totals', 'ssr_period', 'ssr_distributor'] as $key) {
            if (! $checks->get($key)) {
                return false;
            }
        }

        return ($file->stock_report['period_from'] ?? null) === $file->period->toDateString()
            && ($file->stock_report['period_to'] ?? null) === $file->period->copy()->endOfMonth()->toDateString()
            && is_array($file->stock_report['items'] ?? null);
    }
}
