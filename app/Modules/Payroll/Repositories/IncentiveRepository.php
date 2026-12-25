<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Payroll\Support\IncentiveBasis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Medical rep incentive for payroll and Home.
 *
 * Before the per-pack start month (IncentiveBasis): from the company's own invoices (goods leaving its stock).
 * Every invoice, return invoice and credit note of the month counts for the medical rep credited on each line:
 * a return or a cancellation takes its incentive back. Transfers out earn nothing. Distributors' files play no part.
 *
 * From the start month: the per-pack incentive on direct invoices and on confirmed distributor customer-wise
 * files, credited through customer and product rep assignments (PackPreviewRepository::lines). Invoices to
 * distributors earn nothing. Lines held for review earn nothing until resolved.
 *
 * Sales are at Ex-FP (units × Ex-FP price) either way.
 */
class IncentiveRepository
{
    public function __construct(private readonly InvoiceLineRepository $invoiceLines, private readonly PackPreviewRepository $packs) {}

    /** The month's per-pack lines, with the same filters as the invoice queries. */
    private function packLines(CarbonImmutable $period, array $filters): Collection
    {
        $month = $period->startOfMonth();

        return $this->packs->lines($month, $month->endOfMonth(), $filters['scope'] ?? null, $filters['rep'] ?? null)
            ->when($filters['rep'] ?? null, fn ($lines, $id) => $lines->where('rep_id', $id))
            ->when($filters['distributor'] ?? null, fn ($lines, $id) => $lines->filter(fn ($l) => (int) $l['distributor_id'] === (int) $id))
            ->when($filters['product'] ?? null, fn ($lines, $id) => $lines->filter(fn ($l) => (int) $l['product_id'] === (int) $id));
    }

    /** The same four figures as SUMS. "invoices" counts the invoices and files the lines come from. */
    private static function sums(Collection $lines, bool $earned = true): object
    {
        return (object) [
            'invoices' => $lines->pluck('reference')->unique()->count(),
            'units' => (float) $lines->sum('units'),
            'sales' => round((float) $lines->sum('exfp'), 2),
            // Unassigned lines show what they would earn once a rep is assigned.
            'incentive' => round((float) ($earned ? $lines->sum('amount') : $lines->sum(fn ($l) => $l['units'] > 0 ? $l['units'] * $l['rate'] : 0)), 2),
        ];
    }

    /** @param  array{scope?: ?list<int>, distributor?: ?int, product?: ?int, rep?: ?int}  $filters */
    public function lines(CarbonImmutable $period, array $filters = []): Builder
    {
        return $this->invoiceLines->sold($period, filters: $filters);
    }

    private const SUMS = 'COUNT(DISTINCT CASE WHEN i.kind = \'invoice\' THEN i.id END) AS invoices,
        COALESCE(SUM(il.units), 0) AS units, COALESCE(SUM(il.units * il.exfp_price), 0) AS sales, COALESCE(SUM(il.incentive), 0) AS incentive';

    /**
     * Sales and incentive per medical rep, keyed by rep id.
     *
     * @return Collection<int, object{medical_rep_id: int, invoices: int, units: float, sales: float, incentive: float}>
     */
    public function byRep(CarbonImmutable $period, array $filters = []): Collection
    {
        if (IncentiveBasis::perPack($period)) {
            return $this->packLines($period, $filters)->whereNotNull('rep_id')->groupBy('rep_id')
                ->map(fn ($lines, $id) => (object) (['medical_rep_id' => (int) $id] + (array) self::sums($lines)));
        }

        return $this->lines($period, $filters)->whereRaw(InvoiceLineRepository::REP.' IS NOT NULL')
            ->groupByRaw(InvoiceLineRepository::REP)->selectRaw(InvoiceLineRepository::REP.' AS medical_rep_id, '.self::SUMS)->get()->keyBy('medical_rep_id');
    }

    /** Invoices of the month with no medical rep chosen: their incentive goes to nobody. */
    public function unassigned(CarbonImmutable $period, array $filters = []): object
    {
        if (IncentiveBasis::perPack($period)) {
            return self::sums($this->packLines($period, array_diff_key($filters, ['rep' => true]))->whereNull('rep_id'), earned: false);
        }

        return $this->lines($period, array_diff_key($filters, ['rep' => true]))->whereRaw(InvoiceLineRepository::REP.' IS NULL')->selectRaw(self::SUMS)->first();
    }

    /** Everything invoiced in the month, with or without a rep. */
    public function total(CarbonImmutable $period, array $filters = []): object
    {
        if (IncentiveBasis::perPack($period)) {
            return self::sums($this->packLines($period, $filters));
        }

        return $this->lines($period, $filters)->selectRaw(self::SUMS)->first();
    }

    /** One rep's incentive by who was billed (a distributor, or a direct customer), for the payslip. */
    public function byAccount(CarbonImmutable $period, int $repId): array
    {
        if (IncentiveBasis::perPack($period)) {
            // Direct customers by name; distributor files by distributor.
            return $this->packLines($period, ['rep' => $repId])
                ->groupBy(fn ($l) => $l['source'] === 'Direct' ? 'c:'.$l['customer_id'] : 'd:'.$l['distributor_id'])
                ->map(fn ($lines) => (object) ([
                    'name' => $lines->first()['source'] === 'Direct' ? $lines->first()['customer'] : $lines->first()['distributor'].' customers',
                    'area' => $lines->first()['source'] === 'Direct' ? 'Direct' : 'Customer-wise file',
                ] + (array) self::sums($lines)))
                ->sortByDesc('incentive')->values()->all();
        }

        return $this->lines($period, ['rep' => $repId])
            ->join('distributors as d', 'd.id', '=', 'i.distributor_id')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->groupBy('i.distributor_id', 'i.customer_id', 'd.name', 'd.city', 'c.name', 'c.area')
            ->orderByRaw('SUM(il.incentive) DESC')
            ->selectRaw('COALESCE(c.name, d.name) AS name, COALESCE(c.area, d.city) AS area, '.self::SUMS)
            ->get()->all();
    }

    /**
     * Incentive per medical rep over any dates (reports), each month on its own basis: invoices before the
     * per-pack start month, packs from it. A per-pack month counts whole (files are monthly). Keyed by rep id;
     * key 0 is the lines with no rep, which earn nothing (as on invoices), so the totals equal what payroll pays.
     *
     * @param  array{scope?: ?list<int>, account?: ?string, product?: ?int, rep?: ?int}  $filters
     * @return Collection<int, object{invoices: int, units: float, bonus: float, value_tp: float, sales: float, incentive: float}>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, array $filters = []): Collection
    {
        $packsFrom = IncentiveBasis::packsFrom();
        $invoicesTo = $packsFrom !== null && $packsFrom->lte($to) ? $packsFrom->subDay() : $to;
        $rows = collect();

        if ($from->lte($invoicesTo)) {
            $rows = $this->invoiceLines->between($from, $invoicesTo, $filters)
                ->groupByRaw(InvoiceLineRepository::REP)
                ->selectRaw(InvoiceLineRepository::REP." AS rep_id, COUNT(DISTINCT CASE WHEN i.kind = 'invoice' THEN i.id END) AS invoices,
                    COALESCE(SUM(il.units), 0) AS units, COALESCE(SUM(il.bonus), 0) AS bonus, COALESCE(SUM(il.value), 0) AS value_tp,
                    COALESCE(SUM(il.units * il.exfp_price), 0) AS sales, COALESCE(SUM(".InvoiceLineRepository::EARNED.'), 0) AS incentive')
                ->get()->mapWithKeys(fn ($r) => [(int) $r->rep_id => array_map('floatval', array_diff_key((array) $r, ['rep_id' => 1]))]);
        }

        if ($packsFrom !== null && $packsFrom->lte($to)) {
            [$kind, $id] = array_pad(explode(':', (string) ($filters['account'] ?? ''), 2), 2, null);
            $this->packs->lines($from->max($packsFrom)->startOfMonth(), $to, $filters['scope'] ?? null, $filters['rep'] ?? null)
                ->when($filters['rep'] ?? null, fn ($lines, $rep) => $lines->where('rep_id', $rep))
                ->when($filters['product'] ?? null, fn ($lines, $product) => $lines->filter(fn ($l) => (int) $l['product_id'] === (int) $product))
                ->when($kind === 'c', fn ($lines) => $lines->filter(fn ($l) => $l['source'] === 'Direct' && (int) $l['customer_id'] === (int) $id))
                ->when($kind === 'd', fn ($lines) => $lines->filter(fn ($l) => $l['source'] !== 'Direct' && (int) $l['distributor_id'] === (int) $id))
                ->groupBy(fn ($l) => (int) $l['rep_id'])
                ->each(function (Collection $lines, int $rep) use ($rows) {
                    $sums = (array) self::sums($lines);
                    $add = ['invoices' => $sums['invoices'], 'units' => $sums['units'], 'bonus' => (float) $lines->sum('bonus'),
                        'value_tp' => round((float) $lines->sum(fn ($l) => $l['gross'] - $l['discount']), 2), 'sales' => $sums['sales'], 'incentive' => $sums['incentive']];
                    $before = $rows->get($rep, array_fill_keys(array_keys($add), 0.0));
                    $rows->put($rep, array_map(fn ($k) => $before[$k] + $add[$k], array_combine(array_keys($add), array_keys($add))));
                });
        }

        return $rows->map(fn ($r) => (object) $r);
    }
}
