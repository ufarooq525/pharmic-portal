<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Medical rep incentive, from the company's own invoices (goods leaving its stock). Every invoice,
 * return invoice and credit note of the month counts for the medical rep chosen on it: a return or a
 * cancellation takes its incentive back. Transfers out earn nothing. Distributors' monthly files are
 * statistics only and play no part here.
 *
 * Sales are at Ex-FP (units × Ex-FP price), the base the incentive % is taken on.
 */
class IncentiveRepository
{
    /**
     * @param  array{scope?: ?list<int>, distributor?: ?int, product?: ?int, rep?: ?int}  $filters
     */
    public function lines(CarbonImmutable $period, array $filters = []): Builder
    {
        return DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->whereBetween('i.period', [Period::start($period), Period::end($period)])
            ->where('i.kind', '!=', InvoiceKind::TransferOut->value)
            ->when($filters['scope'] ?? null, fn ($q, $ids) => $q->whereIn('i.distributor_id', $ids))
            ->when($filters['distributor'] ?? null, fn ($q, $id) => $q->where('i.distributor_id', $id))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('il.product_id', $id))
            ->when($filters['rep'] ?? null, fn ($q, $id) => $q->where('i.medical_rep_id', $id));
    }

    private const SUMS = 'COUNT(DISTINCT CASE WHEN i.kind = \'invoice\' THEN i.id END) AS invoices,
        COALESCE(SUM(il.units), 0) AS units, COALESCE(SUM(il.units * il.exfp_price), 0) AS sales, COALESCE(SUM(il.incentive), 0) AS incentive';

    /**
     * Sales and incentive per medical rep, keyed by rep id.
     *
     * @return \Illuminate\Support\Collection<int, object{medical_rep_id: int, invoices: int, units: float, sales: float, incentive: float}>
     */
    public function byRep(CarbonImmutable $period, array $filters = []): \Illuminate\Support\Collection
    {
        return $this->lines($period, $filters)->whereNotNull('i.medical_rep_id')
            ->groupBy('i.medical_rep_id')->selectRaw('i.medical_rep_id, '.self::SUMS)->get()->keyBy('medical_rep_id');
    }

    /** Invoices of the month with no medical rep chosen: their incentive goes to nobody. */
    public function unassigned(CarbonImmutable $period, array $filters = []): object
    {
        return $this->lines($period, array_diff_key($filters, ['rep' => true]))->whereNull('i.medical_rep_id')->selectRaw(self::SUMS)->first();
    }

    /** Everything invoiced in the month, with or without a rep. */
    public function total(CarbonImmutable $period, array $filters = []): object
    {
        return $this->lines($period, $filters)->selectRaw(self::SUMS)->first();
    }

    /** One rep's incentive by who was billed (a distributor, or a direct customer), for the payslip. */
    public function byAccount(CarbonImmutable $period, int $repId): array
    {
        return $this->lines($period, ['rep' => $repId])
            ->join('distributors as d', 'd.id', '=', 'i.distributor_id')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->groupBy('i.distributor_id', 'i.customer_id', 'd.name', 'd.city', 'c.name', 'c.area')
            ->orderByRaw('SUM(il.incentive) DESC')
            ->selectRaw('COALESCE(c.name, d.name) AS name, COALESCE(c.area, d.city) AS area, '.self::SUMS)
            ->get()->all();
    }
}
