<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Sales\Support\DistributorDiscount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales and gross profit. Sales are direct-customer invoices plus the distributors' customer-wise
 * files less the distributor discount; invoices to distributors are a separate channel, shown apart
 * and left out of the totals unless chosen on their own. Invoice values come from signed invoice
 * snapshots, file values from the prices copied in at confirm.
 */
class ProfitRepository
{
    /** The channels, in display order. "distributor" is invoices to distributors (shipments). */
    public const CHANNELS = ['direct' => 'Direct customers', 'files' => 'Distributor customers', 'distributor' => 'Shipped to distributors'];

    /** The medical rep of a file line: its saved credit, or the customer's rep for lines saved before credits. */
    public const FILE_REP = '(CASE WHEN sl.rep_source IS NULL THEN (SELECT MIN(cmr.medical_rep_id) FROM customer_medical_rep cmr WHERE cmr.customer_id = sl.customer_id) ELSE sl.credited_rep_id END)';

    private const SUMS = 'SUM(il.units) AS units, SUM(il.bonus) AS bonus,
        SUM(il.value + il.discount_amount) AS gross_tp, SUM(il.discount_amount) AS discount,
        SUM(il.value) AS value_tp, SUM(il.sales_tax) AS sales_tax, SUM(il.withholding_tax) AS withholding_tax,
        SUM(il.total) AS billed, SUM(il.units * il.exfp_price) AS value_exfp,
        SUM(il.units * il.cost_price) AS cost, SUM(il.bonus * il.cost_price) AS bonus_cost,
        SUM(il.bonus * il.bonus_price) AS bonus_value, SUM('.InvoiceLineRepository::EARNED.') AS incentive,
        SUM(CASE WHEN il.units <> 0 AND COALESCE(il.cost_price,0) <= 0 THEN 1 ELSE 0 END) AS missing_cost,
        SUM(CASE WHEN il.units <> 0 AND COALESCE(il.exfp_price,0) <= 0 THEN 1 ELSE 0 END) AS missing_rate,
        SUM(CASE WHEN il.units <> 0 AND (COALESCE(il.cost_price,0) <= 0 OR COALESCE(il.exfp_price,0) <= 0) THEN 1 ELSE 0 END) AS flagged';

    /** The same figures for customer-wise file lines. Net TP is after the distributor discount. */
    private static function fileSums(): string
    {
        $discount = DistributorDiscount::sumSql('sl');

        return "SUM(sl.units) AS units, SUM(sl.bonus_units) AS bonus,
            SUM(sl.value_tp) AS gross_tp, {$discount} AS discount, SUM(sl.value_tp) - {$discount} AS value_tp,
            SUM(sl.sales_tax) AS sales_tax, SUM(sl.withholding_tax) AS withholding_tax,
            SUM(sl.value_tp + sl.sales_tax + sl.withholding_tax) - {$discount} AS billed, SUM(sl.value_exfp) AS value_exfp,
            SUM(sl.units * sl.cost_price) AS cost, SUM(sl.bonus_units * sl.cost_price) AS bonus_cost,
            0 AS bonus_value, SUM(sl.incentive) AS incentive,
            SUM(CASE WHEN sl.units <> 0 AND COALESCE(sl.cost_price,0) <= 0 THEN 1 ELSE 0 END) AS missing_cost,
            SUM(CASE WHEN sl.units <> 0 AND COALESCE(sl.exfp_price,0) <= 0 THEN 1 ELSE 0 END) AS missing_rate,
            SUM(CASE WHEN sl.units <> 0 AND (COALESCE(sl.cost_price,0) <= 0 OR COALESCE(sl.exfp_price,0) <= 0) THEN 1 ELSE 0 END) AS flagged";
    }

    /** Summed per row and added when the same product, month or rep has both invoices and file sales. */
    private const ADDITIVE = ['units', 'bonus', 'gross_tp', 'discount', 'value_tp', 'sales_tax', 'withholding_tax', 'billed', 'value_exfp',
        'cost', 'bonus_cost', 'bonus_value', 'incentive', 'missing_cost', 'missing_rate', 'flagged'];

    private const COLUMNS = [
        'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'],
        'gross_tp' => ['Gross TP incl. charged bonus', 'money'], 'discount' => ['TP discount', 'money'],
        'value_tp' => ['Net trade value (DP)', 'money'], 'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'],
        'billed' => ['Total billed', 'money'], 'value_exfp' => ['Ex-FP value', 'money'], 'cost' => ['Billed cost', 'money'],
        'profit' => ['Gross profit (net TP − cost)', 'money'], 'margin' => ['Margin %', 'pct'],
        'bonus_value' => ['Charged bonus included in TP', 'money'], 'bonus_cost' => ['Bonus cost', 'money'],
        'incentive' => ['Rep incentive', 'money'], 'flagged' => ['Lines for review', 'num'], 'review' => ['Review', 'text'],
    ];

    public function channels(Builder $lines): array
    {
        return $lines->join('distributors as d', 'd.id', '=', 'i.distributor_id')->groupBy('d.is_direct')
            ->selectRaw('d.is_direct,'.self::SUMS)->orderByDesc('d.is_direct')->get()
            ->mapWithKeys(fn ($row) => [$row->is_direct ? 'direct' : 'distributor' => $this->metrics((array) $row)])->all();
    }

    /** @param  Builder|null  $files  the customer-wise file lines in the same dates and filters (alias sl) */
    public function build(Builder $lines, array $filters, ?Builder $files = null): array
    {
        $group = $filters['group'] ?? 'product';
        if (($filters['rep'] ?? null) === 0) {
            $lines->whereRaw(InvoiceLineRepository::REP.' IS NULL');
            $files?->whereRaw(self::FILE_REP.' IS NULL');
        }
        $channel = $filters['channel'] ?? null;
        $direct = fn (Builder $q, bool $is) => $q->whereIn('i.distributor_id', fn ($d) => $d->select('id')->from('distributors')->where('is_direct', $is));
        $channels = $this->channels(clone $lines);
        $fileTotals = $files ? (array) (clone $files)->selectRaw(self::fileSums())->first() : [];
        if (($fileTotals['units'] ?? null) !== null) {
            $channels['files'] = $this->metrics($fileTotals);
        }
        $channels = array_filter(array_replace(array_fill_keys(array_keys(self::CHANNELS), null), $channels));
        // What the totals and rows cover: one chosen channel, or the company's sales (direct + files).
        $included = $channel ? [$channel] : ['direct', 'files'];
        $columns = match ($group) {
            'account' => ['name' => ['Account', 'text'], 'channel' => ['Channel', 'text']],
            'rep' => ['name' => ['Medical rep', 'text']],
            'month' => ['name' => ['Month', 'text']],
            'items' => ['name' => ['Invoice or file', 'text'], 'date' => ['Date', 'text'], 'created' => ['Created', 'text'],
                'customer' => ['Customer', 'text'], 'channel' => ['Channel', 'text'], 'product' => ['Product', 'text'],
                'rate' => ['Trade price (DP)', 'money'], 'exfp_price' => ['Unit Ex-FP', 'money'], 'cost_price' => ['Unit cost', 'money'],
                'per_pack' => ['Profit per pack', 'money']],
            default => ['name' => ['Product', 'text']],
        };
        $columns += self::COLUMNS;
        // An item price is never additive. Use the channel aggregates for every grouping.
        $counted = array_intersect_key($channels, array_flip($included));
        $totals = array_fill_keys(array_keys($columns), null);
        foreach (self::COLUMNS as $key => [, $kind]) {
            if (in_array($kind, ['num', 'money'], true)) {
                $totals[$key] = array_sum(array_column($counted, $key));
            }
        }
        foreach (['missing_cost', 'missing_rate'] as $key) {
            $totals[$key] = array_sum(array_column($counted, $key));
        }

        $rows = [];
        if (array_intersect($included, ['direct', 'distributor'])) {
            $rows = $this->grouped($channel === null ? $direct($lines, true) : $direct($lines, $channel === 'direct'), $group);
        }
        if ($files && in_array('files', $included, true)) {
            $rows = $this->merge($rows, $this->groupedFiles($files, $group), $group);
        }

        return [
            'columns' => $columns, 'rows' => $rows,
            'totals' => $this->metrics($totals), 'totalsLabel' => $channel ? 'Total' : 'Sales total', 'channels' => $channels,
        ];
    }

    private function metrics(array $row): array
    {
        $row['review'] = implode(' and ', array_filter([$row['missing_cost'] ? 'Missing cost' : null, $row['missing_rate'] ? 'Missing Ex-FP' : null]));
        // Gross profit is net trade value less billed cost. A missing Ex-FP is flagged but does not change it.
        $row['profit'] = $row['missing_cost'] ? null : round($row['value_tp'] - $row['cost'], 4);
        $row['margin'] = $row['profit'] !== null && $row['value_tp'] > 0 ? round($row['profit'] / $row['value_tp'] * 100, 2) : null;

        return $row;
    }

    private function grouped(Builder $lines, string $group): array
    {
        if ($group === 'items' || $group === 'account') {
            $lines->join('distributors as d', 'd.id', '=', 'i.distributor_id')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id');
        }
        if ($group === 'items') {
            // Each row is one saved line. No grouping across differently priced packs.
            $lines->selectRaw('i.id AS invoice_id,i.number AS name,COALESCE(i.issued_on,i.period) AS issued,i.created_at,
                COALESCE(i.bill_to_snapshot,c.name,d.name) AS customer,d.is_direct,il.product_name AS product,il.rate,il.exfp_price,il.cost_price')
                ->groupBy('il.id', 'i.id', 'i.number', 'i.issued_on', 'i.period', 'i.created_at', 'i.bill_to_snapshot', 'c.name', 'd.name', 'd.is_direct', 'il.product_name', 'il.rate', 'il.exfp_price', 'il.cost_price')
                ->orderByDesc('flagged')->orderByDesc('issued')->orderByDesc('i.id')->orderBy('il.id');
        } elseif ($group === 'rep') {
            $lines->leftJoin('medical_reps as mr', 'mr.id', '=', DB::raw(InvoiceLineRepository::REP))
                ->selectRaw(InvoiceLineRepository::REP." AS rep_id, COALESCE(mr.name, 'No medical rep') AS name")
                ->groupByRaw(InvoiceLineRepository::REP.', mr.name')
                ->orderByDesc('value_tp')->orderBy('name')->orderBy('rep_id');
        } elseif ($group === 'month') {
            $lines->selectRaw('SUBSTR(COALESCE(i.issued_on,i.period),1,7) AS month_key')
                ->groupByRaw('SUBSTR(COALESCE(i.issued_on,i.period),1,7)')->orderBy('month_key');
        } elseif ($group === 'account') {
            $lines->selectRaw('i.customer_id,i.distributor_id,d.is_direct,COALESCE(c.name,d.name) AS name,COALESCE(c.area,d.city) AS area')
                ->groupBy('i.customer_id', 'i.distributor_id', 'd.is_direct', 'c.name', 'd.name', 'c.area', 'd.city')->orderByDesc('value_tp')->orderBy('name')->orderBy('i.distributor_id')->orderBy('i.customer_id');
        } else {
            $lines->join('products as p', 'p.id', '=', 'il.product_id')->selectRaw('p.name,il.product_id')
                ->groupBy('il.product_id', 'p.name')->orderByDesc('value_tp')->orderBy('il.product_id');
        }

        return $lines->selectRaw(self::SUMS)->get()->map(function ($record) use ($group) {
            $row = $this->metrics((array) $record);
            if (isset($row['is_direct'])) {
                $row['channel'] = self::CHANNELS[$row['is_direct'] ? 'direct' : 'distributor'];
            }
            if ($group === 'items') {
                $row['date'] = CarbonImmutable::parse($row['issued'])->format('d-m-Y');
                $row['created'] = fmt_timestamp($row['created_at']);
                $row['per_pack'] = $row['profit'] === null || ! $row['units'] ? null : round($row['profit'] / $row['units'], 2);
            } elseif ($group === 'month') {
                $row['name'] = CarbonImmutable::parse($row['month_key'].'-01')->format('F Y');
            }

            return $row;
        })->all();
    }

    /** File lines grouped like the invoice rows: by product, month, rep, the distributor's customer, or each line. */
    private function groupedFiles(Builder $files, string $group): array
    {
        if ($group === 'items' || $group === 'account') {
            $files->join('distributors as d', 'd.id', '=', 'sl.distributor_id')->join('customers as c', 'c.id', '=', 'sl.customer_id');
        }
        if ($group === 'items') {
            $files->join('imports as f', 'f.id', '=', 'sl.import_id')->join('products as p', 'p.id', '=', 'sl.product_id')
                ->selectRaw('f.original_name AS name, sl.period AS issued, c.name AS customer, d.name AS distributor, p.name AS product,
                    sl.trade_price AS rate, sl.exfp_price, sl.cost_price')
                ->groupBy('sl.id', 'f.original_name', 'sl.period', 'c.name', 'd.name', 'p.name', 'sl.trade_price', 'sl.exfp_price', 'sl.cost_price')
                ->orderByDesc('flagged')->orderByDesc('issued')->orderBy('sl.id');
        } elseif ($group === 'rep') {
            $files->leftJoin('medical_reps as mr', 'mr.id', '=', DB::raw(self::FILE_REP))
                ->selectRaw(self::FILE_REP." AS rep_id, COALESCE(mr.name, 'No medical rep') AS name")
                ->groupByRaw(self::FILE_REP.', mr.name');
        } elseif ($group === 'month') {
            $files->selectRaw('SUBSTR(sl.period,1,7) AS month_key')->groupByRaw('SUBSTR(sl.period,1,7)');
        } elseif ($group === 'account') {
            $files->selectRaw('sl.customer_id, sl.distributor_id, c.name, d.name AS distributor, c.area')
                ->groupBy('sl.customer_id', 'sl.distributor_id', 'c.name', 'd.name', 'c.area')->orderByDesc('value_tp')->orderBy('c.name');
        } else {
            $files->join('products as p', 'p.id', '=', 'sl.product_id')->selectRaw('p.name, sl.product_id')->groupBy('sl.product_id', 'p.name');
        }

        return $files->selectRaw(self::fileSums())->get()->map(function ($record) use ($group) {
            $row = $this->metrics((array) $record);
            if ($group === 'items') {
                $row += ['invoice_id' => null, 'is_direct' => false, 'channel' => self::CHANNELS['files'], 'created' => '',
                    'date' => CarbonImmutable::parse($row['issued'])->format('M Y')];
                $row['customer'] = $row['customer'].' · '.$row['distributor'];
                $row['per_pack'] = $row['profit'] === null || ! $row['units'] ? null : round($row['profit'] / $row['units'], 2);
            } elseif ($group === 'account') {
                $row += ['is_direct' => false, 'channel' => self::CHANNELS['files']];
                $row['area'] = trim(($row['area'] ?? '').' · '.$row['distributor'], ' ·');
            } elseif ($group === 'month') {
                $row['name'] = CarbonImmutable::parse($row['month_key'].'-01')->format('F Y');
            }
            if ($group === 'product') {
                $row['product_id'] = (int) $row['product_id'];
            }

            return $row;
        })->all();
    }

    /** Adds file rows to invoice rows. The same product, month or rep becomes one row; accounts and lines stay apart. */
    private function merge(array $rows, array $files, string $group): array
    {
        $key = ['product' => 'product_id', 'month' => 'month_key', 'rep' => 'rep_id'][$group] ?? null;
        if ($key === null) {
            $all = array_merge($rows, $files);
            if ($group === 'account') {
                usort($all, fn ($a, $b) => $b['value_tp'] <=> $a['value_tp'] ?: strcmp((string) $a['name'], (string) $b['name']));
            }

            return $all;
        }
        $merged = [];
        foreach (array_merge($rows, $files) as $row) {
            $id = (string) ($row[$key] ?? '');
            if (! isset($merged[$id])) {
                $merged[$id] = $row;

                continue;
            }
            foreach (self::ADDITIVE as $column) {
                $merged[$id][$column] = (float) $merged[$id][$column] + (float) $row[$column];
            }
            $merged[$id] = $this->metrics($merged[$id]);
        }
        $merged = array_values($merged);
        usort($merged, $group === 'month'
            ? fn ($a, $b) => strcmp($a['month_key'], $b['month_key'])
            : fn ($a, $b) => $b['value_tp'] <=> $a['value_tp'] ?: strcmp((string) $a['name'], (string) $b['name']));

        return $merged;
    }
}
