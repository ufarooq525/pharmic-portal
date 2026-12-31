<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Payroll\Support\IncentiveBasis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Medical rep incentive for payroll and Home: the incentive % plus, from the per-pack start month, the per-pack
 * incentive. The two are added together.
 *
 * Incentive % (every month): from the company's own invoices (goods leaving its stock), Ex-FP value × the
 * product's incentive %. Every invoice, return invoice and credit note of the month counts for the medical rep
 * credited on each line: a return or a cancellation takes its incentive back. Transfers out earn nothing.
 *
 * Per pack (from the start month, IncentiveBasis): packs × the product's incentive per pack, on direct invoices and
 * on confirmed distributor customer-wise files, credited through customer and product rep assignments
 * (PackPreviewRepository::lines). Lines held for review, or with no rep, earn nothing until resolved.
 *
 * Units, sales and invoice counts are the invoices' (the % basis); the per-pack part adds only its amount.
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
        $percent = $this->lines($period, $filters)->whereRaw(InvoiceLineRepository::REP.' IS NOT NULL')
            ->groupByRaw(InvoiceLineRepository::REP)->selectRaw(InvoiceLineRepository::REP.' AS medical_rep_id, '.self::SUMS)->get()->keyBy('medical_rep_id');
        $packs = IncentiveBasis::perPack($period)
            ? $this->packLines($period, $filters)->whereNotNull('rep_id')->groupBy('rep_id')->map(fn ($lines) => self::sums($lines))
            : collect();

        return $percent->keys()->merge($packs->keys())->unique()->mapWithKeys(fn ($id) => [(int) $id => self::combine(
            $percent->get($id), $packs->get($id), ['medical_rep_id' => (int) $id]
        )]);
    }

    /**
     * The invoices' figures with the incentive split into its two parts and added up.
     *
     * @return object{invoices: int, units: float, sales: float, percent_incentive: float, pack_incentive: float, packs: float, incentive: float}
     */
    private static function combine(?object $percent, ?object $packs, array $extra = []): object
    {
        $byPercent = round((float) ($percent?->incentive ?? 0), 2);
        $byPack = round((float) ($packs?->incentive ?? 0), 2);

        return (object) ($extra + [
            'invoices' => (int) ($percent?->invoices ?? 0), 'units' => (float) ($percent?->units ?? 0), 'sales' => round((float) ($percent?->sales ?? 0), 2),
            'percent_incentive' => $byPercent, 'pack_incentive' => $byPack, 'packs' => (float) ($packs?->units ?? 0),
            'incentive' => round($byPercent + $byPack, 2),
        ]);
    }

    /** Invoices of the month with no medical rep chosen: their incentive goes to nobody. */
    public function unassigned(CarbonImmutable $period, array $filters = []): object
    {
        $filters = array_diff_key($filters, ['rep' => true]);

        return self::combine(
            $this->lines($period, $filters)->whereRaw(InvoiceLineRepository::REP.' IS NULL')->selectRaw(self::SUMS)->first(),
            IncentiveBasis::perPack($period) ? self::sums($this->packLines($period, $filters)->whereNull('rep_id'), earned: false) : null,
        );
    }

    /** Everything invoiced in the month, with or without a rep. */
    public function total(CarbonImmutable $period, array $filters = []): object
    {
        return self::combine(
            $this->lines($period, $filters)->selectRaw(self::SUMS)->first(),
            IncentiveBasis::perPack($period) ? self::sums($this->packLines($period, $filters)) : null,
        );
    }

    /**
     * One rep's incentive by who was billed, for the payslip: the incentive % by invoice account (a distributor, or a
     * direct customer), then, from the per-pack start month, the per-pack incentive by direct customer and by
     * distributor file. Each line says which part it is ('basis' percent or pack).
     */
    public function byAccount(CarbonImmutable $period, int $repId): array
    {
        $percent = $this->lines($period, ['rep' => $repId])
            ->join('distributors as d', 'd.id', '=', 'i.distributor_id')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->groupBy('i.distributor_id', 'i.customer_id', 'd.name', 'd.city', 'c.name', 'c.area')
            ->orderByRaw('SUM(il.incentive) DESC')
            ->selectRaw('COALESCE(c.name, d.name) AS name, COALESCE(c.area, d.city) AS area, '.self::SUMS)
            ->get()->map(fn ($row) => (object) (['basis' => 'percent'] + (array) $row))->all();
        if (! IncentiveBasis::perPack($period)) {
            return $percent;
        }

        // Direct customers by name; distributor files by distributor.
        $packs = $this->packLines($period, ['rep' => $repId])
            ->groupBy(fn ($l) => $l['source'] === 'Direct' ? 'c:'.$l['customer_id'] : 'd:'.$l['distributor_id'])
            ->map(fn ($lines) => (object) ([
                'basis' => 'pack',
                'name' => $lines->first()['source'] === 'Direct' ? $lines->first()['customer'] : $lines->first()['distributor'].' customers',
                'area' => $lines->first()['source'] === 'Direct' ? 'Direct' : 'Customer-wise file',
            ] + (array) self::sums($lines)))
            ->sortByDesc('incentive')->values()->all();

        return [...$percent, ...$packs];
    }

    /**
     * Incentive per medical rep over any dates (reports), as payroll pays it: the incentive % on every invoice in the
     * dates, plus the per-pack incentive for months from the per-pack start month (a per-pack month counts whole:
     * files are monthly). Units, bonus and sales are the invoices'. Keyed by rep id; key 0 is the lines with no rep,
     * which earn nothing, so the totals equal what payroll pays.
     *
     * @param  array{scope?: ?list<int>, account?: ?string, product?: ?int, rep?: ?int}  $filters
     * @return Collection<int, object{invoices: int, units: float, bonus: float, value_tp: float, sales: float, percent_incentive: float, pack_incentive: float, incentive: float}>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to, array $filters = []): Collection
    {
        $packsFrom = IncentiveBasis::packsFrom();
        $blank = ['invoices' => 0.0, 'units' => 0.0, 'bonus' => 0.0, 'value_tp' => 0.0, 'sales' => 0.0, 'percent_incentive' => 0.0, 'pack_incentive' => 0.0];
        $rows = $this->invoiceLines->between($from, $to, $filters)
            ->groupByRaw(InvoiceLineRepository::REP)
            ->selectRaw(InvoiceLineRepository::REP." AS rep_id, COUNT(DISTINCT CASE WHEN i.kind = 'invoice' THEN i.id END) AS invoices,
                COALESCE(SUM(il.units), 0) AS units, COALESCE(SUM(il.bonus), 0) AS bonus, COALESCE(SUM(il.value), 0) AS value_tp,
                COALESCE(SUM(il.units * il.exfp_price), 0) AS sales, COALESCE(SUM(".InvoiceLineRepository::EARNED.'), 0) AS percent_incentive')
            ->get()->mapWithKeys(fn ($r) => [(int) $r->rep_id => array_map('floatval', array_diff_key((array) $r, ['rep_id' => 1])) + $blank]);

        if ($packsFrom !== null && $packsFrom->lte($to)) {
            [$kind, $id] = array_pad(explode(':', (string) ($filters['account'] ?? ''), 2), 2, null);
            $this->packs->lines($from->max($packsFrom)->startOfMonth(), $to, $filters['scope'] ?? null, $filters['rep'] ?? null)
                ->when($filters['rep'] ?? null, fn ($lines, $rep) => $lines->where('rep_id', $rep))
                ->when($filters['product'] ?? null, fn ($lines, $product) => $lines->filter(fn ($l) => (int) $l['product_id'] === (int) $product))
                ->when($kind === 'c', fn ($lines) => $lines->filter(fn ($l) => $l['source'] === 'Direct' && (int) $l['customer_id'] === (int) $id))
                ->when($kind === 'd', fn ($lines) => $lines->filter(fn ($l) => $l['source'] !== 'Direct' && (int) $l['distributor_id'] === (int) $id))
                ->groupBy(fn ($l) => (int) $l['rep_id'])
                ->each(function (Collection $lines, int $rep) use ($rows, $blank) {
                    $row = $rows->get($rep, $blank);
                    $row['pack_incentive'] += self::sums($lines)->incentive;
                    $rows->put($rep, $row);
                });
        }

        $rows = $rows->map(fn ($r) => $r + ['incentive' => round($r['percent_incentive'] + $r['pack_incentive'], 2)]);

        return $rows->map(fn ($r) => (object) $r);
    }
}
