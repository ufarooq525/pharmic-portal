<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** A distributor's physical packs. Never post these figures to company stock or the ledger. */
class DistributorStockRepository
{
    public function __construct(private readonly InvoiceLineRepository $invoices) {}

    public function month(Distributor $distributor, CarbonImmutable $period): array
    {
        $products = Product::orderBy('name')->pluck('name', 'id');
        $files = $distributor->imports()->where('status', ImportStatus::Confirmed)
            ->where('period', '<', $period->addMonth()->toDateString())
            ->get(['id', 'period', 'stock_report', 'stock_report_checks'])
            ->keyBy(fn ($f) => $f->period->format('Y-m'));
        // No continuity through a missing file. Only fetch movements in the unbroken sequence.
        $start = $period;
        while ($files->has($start->subMonth()->format('Y-m'))) {
            $start = $start->subMonth();
        }
        $files = $files->filter(fn ($f) => $f->period->gte($start));
        $openings = DB::table('distributor_openings')->where('distributor_id', $distributor->id)
            ->whereBetween('period', [$start->toDateString(), $period->toDateString()])->get()
            ->groupBy(fn ($r) => substr($r->period, 0, 7));
        $deliveries = $this->invoices->sold($start, $period, ['distributor' => $distributor->id])
            ->whereNull('i.customer_id')->groupBy('i.period', 'il.product_id')
            ->selectRaw('i.period, il.product_id, SUM(il.units + COALESCE(il.bonus, 0)) as packs')->get()
            ->groupBy(fn ($r) => substr($r->period, 0, 7));
        $sales = DB::table('sale_lines')->whereIn('import_id', $files->pluck('id'))
            ->where('distributor_id', $distributor->id)->whereNull('invoice_id')
            ->groupBy('import_id', 'product_id')->selectRaw('import_id, product_id, SUM(units + COALESCE(bonus_units, 0)) as packs')
            ->get()->groupBy('import_id');

        $normalize = fn ($name) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($name));
        $names = $codes = [];
        foreach ($distributor->aliases()->get() as $alias) {
            $names[$normalize($alias->name_in_file)][$alias->product_id] = true;
            if ($alias->code_in_file) {
                $codes[$alias->code_in_file][$alias->product_id] = true;
            }
        }
        $matches = DB::table('import_rows')->whereIn('import_id', $files->whereNotNull('stock_report')->pluck('id'))
            ->whereNotNull('product_id')->distinct()->get(['import_id', 'product_name', 'product_id']);
        $fileNames = [];
        foreach ($matches as $match) {
            $fileNames[$match->import_id][$normalize($match->product_name)][$match->product_id] = true;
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
