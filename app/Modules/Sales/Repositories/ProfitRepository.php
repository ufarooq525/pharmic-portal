<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** All values come from signed invoice snapshots, including the reversal of a return. */
class ProfitRepository
{
    private const SUMS = 'SUM(il.units) AS units, SUM(il.bonus) AS bonus,
        SUM(il.value + il.discount_amount) AS gross_tp, SUM(il.discount_amount) AS discount,
        SUM(il.value) AS value_tp, SUM(il.sales_tax) AS sales_tax, SUM(il.withholding_tax) AS withholding_tax,
        SUM(il.total) AS billed, SUM(il.units * il.exfp_price) AS value_exfp,
        SUM(il.units * il.cost_price) AS cost, SUM(il.bonus * il.cost_price) AS bonus_cost,
        SUM(il.bonus * il.bonus_price) AS bonus_value, SUM('.InvoiceLineRepository::EARNED.') AS incentive,
        SUM(CASE WHEN il.units <> 0 AND COALESCE(il.cost_price,0) <= 0 THEN 1 ELSE 0 END) AS missing_cost,
        SUM(CASE WHEN il.units <> 0 AND COALESCE(il.exfp_price,0) <= 0 THEN 1 ELSE 0 END) AS missing_rate,
        SUM(CASE WHEN il.units <> 0 AND (COALESCE(il.cost_price,0) <= 0 OR COALESCE(il.exfp_price,0) <= 0) THEN 1 ELSE 0 END) AS flagged';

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

    public function build(Builder $lines, array $filters): array
    {
        $group = $filters['group'] ?? 'product';
        if (($filters['rep'] ?? null) === 0) {
            $lines->whereRaw(InvoiceLineRepository::REP.' IS NULL');
        }
        if ($channel = $filters['channel'] ?? null) {
            $lines->whereIn('i.distributor_id', fn ($q) => $q->select('id')->from('distributors')->where('is_direct', $channel === 'direct'));
        }
        $channels = $this->channels(clone $lines);
        $columns = match ($group) {
            'account' => ['name' => ['Account', 'text'], 'channel' => ['Channel', 'text']],
            'rep' => ['name' => ['Medical rep', 'text']],
            'month' => ['name' => ['Month', 'text']],
            'items' => ['name' => ['Invoice', 'text'], 'date' => ['Date', 'text'], 'created' => ['Created', 'text'],
                'customer' => ['Customer', 'text'], 'channel' => ['Channel', 'text'], 'product' => ['Product', 'text'],
                'rate' => ['Trade price (DP)', 'money'], 'exfp_price' => ['Unit Ex-FP', 'money'], 'cost_price' => ['Unit cost', 'money'],
                'per_pack' => ['Profit per pack', 'money']],
            default => ['name' => ['Product', 'text']],
        };
        $columns += self::COLUMNS;
        // An item price is never additive. Use the two channel aggregates for every grouping.
        $totals = array_fill_keys(array_keys($columns), null);
        foreach (self::COLUMNS as $key => [, $kind]) {
            if (in_array($kind, ['num', 'money'], true)) {
                $totals[$key] = array_sum(array_column($channels, $key));
            }
        }
        foreach (['missing_cost', 'missing_rate'] as $key) {
            $totals[$key] = array_sum(array_column($channels, $key));
        }

        return [
            'columns' => $columns, 'rows' => $this->grouped($lines, $group),
            'totals' => $this->metrics($totals), 'totalsLabel' => 'Total', 'channels' => $channels,
        ];
    }

    /** Home uses the report's month groups and the same missing-price safeguards in one query. */
    public function invoiceMonths(Builder $lines): array
    {
        $lines->selectRaw('COUNT(DISTINCT i.id) AS documents');

        return array_column($this->grouped($lines, 'month'), null, 'month_key');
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
                $row['channel'] = $row['is_direct'] ? 'Direct' : 'Distributor';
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
}
