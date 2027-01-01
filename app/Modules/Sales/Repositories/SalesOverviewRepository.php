<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Sales\Support\DistributorDiscount;
use App\Modules\Sales\Support\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every sale of a month in one place, at trade price:
 *  - distributors: what we invoiced each distributor, next to what that distributor reports selling
 *    on to its customers (their customer-wise file). This is a monthly comparison only;
 *  - direct: what we invoiced our own direct customers.
 * Invoices less return invoices and credit notes, by the date each was issued (as on Home and the reports: a
 * credit note issued in December counts in December); transfers out are not sales.
 */
class SalesOverviewRepository
{
    // Each distributor's customers live on Distributor customers (one home for that list).
    public const VIEWS = ['distributors' => 'By distributor', 'direct' => 'Direct customers'];

    public function __construct(
        private readonly InvoiceLineRepository $invoiceLines,
    ) {}

    /** The month's invoice lines by issue date, with the page's filters. */
    private function invoiced(CarbonImmutable $period, array $filters): Builder
    {
        return $this->invoiceLines->between($period->startOfMonth(), $period->endOfMonth(), array_diff_key($filters, ['distributor' => 1]))
            ->when($filters['distributor'] ?? null, fn ($q, $id) => $q->where('i.distributor_id', $id));
    }

    /** @param  array{distributor?: ?int, product?: ?int, rep?: ?int, scope?: ?list<int>}  $filters */
    public function build(string $view, CarbonImmutable $period, array $filters): array
    {
        return match ($view) {
            'direct' => $this->direct($period, $filters),
            default => $this->distributors($period, $filters),
        };
    }

    /** The headline figures for the month, whatever the view. */
    public function totals(CarbonImmutable $period, array $filters): array
    {
        $invoiced = $this->invoiced($period, $filters)
            ->selectRaw('COALESCE(SUM(CASE WHEN i.customer_id IS NULL THEN il.value END), 0) AS to_distributors,
                COALESCE(SUM(CASE WHEN i.customer_id IS NOT NULL THEN il.value END), 0) AS to_direct')->first();
        $files = $this->files($period, $filters)->selectRaw('COALESCE(SUM(sl.value_tp), 0) AS value, COUNT(DISTINCT sl.customer_id) AS customers, COALESCE('.DistributorDiscount::sumSql('sl').', 0) AS discount')->first();
        $filesNet = round((float) $files->value - (float) $files->discount, 2);

        return [
            'to_distributors' => (float) $invoiced->to_distributors,
            'to_direct' => (float) $invoiced->to_direct,
            'by_distributors' => (float) $files->value,
            'files_net' => $filesNet,
            'sales' => round((float) $invoiced->to_direct + $filesNet, 2),
            'customers' => (int) $files->customers,
        ];
    }

    private function distributors(CarbonImmutable $period, array $filters): array
    {
        $invoiced = $this->invoiced($period, $filters)->whereNull('i.customer_id')
            ->groupBy('i.distributor_id')
            ->selectRaw('i.distributor_id, SUM(il.units) AS units, SUM(il.bonus) AS bonus, SUM(il.value) AS value')
            ->get()->keyBy('distributor_id');
        $sold = $this->files($period, $filters)->groupBy('sl.distributor_id')
            ->selectRaw('sl.distributor_id, SUM(sl.units) AS units, SUM(sl.bonus_units) AS bonus, SUM(sl.value_tp) AS value, COUNT(DISTINCT sl.customer_id) AS customers')
            ->get()->keyBy('distributor_id');

        $rows = Distributor::query()->sendsFiles()->orderBy('name')
            ->when($filters['scope'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))
            ->when($filters['distributor'] ?? null, fn ($q, $id) => $q->whereKey($id))
            // Check the whole month independently of the product and rep filters.
            ->select(['id', 'name', 'city'])
            ->withExists(['imports as confirmed_file' => fn ($q) => $q
                ->whereDate('period', $period)->where('status', ImportStatus::Confirmed)])
            ->get()
            ->map(function (Distributor $d) use ($invoiced, $sold) {
                $in = $invoiced->get($d->id);
                $out = $sold->get($d->id);

                return [
                    'distributor' => $d->name, 'city' => $d->city,
                    'invoiced_units' => (float) ($in->units ?? 0), 'invoiced_value' => (float) ($in->value ?? 0),
                    'sold_units' => $out ? (float) $out->units : null, 'sold_value' => $out ? (float) $out->value : null,
                    'customers' => $out ? (int) $out->customers : null,
                    'difference' => $out ? (float) ($in->units ?? 0) - (float) $out->units : null,
                    '_missing' => $out ? null : ($d->confirmed_file ? 'Confirmed file · No matching sales' : 'No confirmed file'),
                ];
            });

        return ReportTable::make([
            'distributor' => ['Distributor', 'text'], 'city' => ['City', 'text'],
            'invoiced_units' => ['We invoiced (units)', 'num'], 'invoiced_value' => ['We invoiced (Rs TP)', 'money'],
            'sold_units' => ['They sold on (units)', 'num'], 'sold_value' => ['They sold on (Rs TP)', 'money'],
            'customers' => ['Their customers', 'num'], 'difference' => ['Monthly difference (units)', 'diff'],
        ], $rows);
    }

    private function direct(CarbonImmutable $period, array $filters): array
    {
        $rows = $this->invoiced($period, $filters)->whereNotNull('i.customer_id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->leftJoin('medical_reps as mr', 'mr.id', '=', DB::raw(InvoiceLineRepository::REP))
            ->groupBy('c.id', 'c.name', 'c.area')
            ->selectRaw("c.name AS customer, c.area, GROUP_CONCAT(DISTINCT mr.name) AS rep, COUNT(DISTINCT CASE WHEN i.kind = 'invoice' THEN i.id END) AS invoices,
                SUM(il.units) AS units, SUM(il.bonus) AS bonus, SUM(il.value) AS value, SUM(il.total) AS gross")
            ->orderByDesc('value')->get()
            ->map(fn ($r) => ['rep' => $r->rep ?? '–'] + (array) $r);

        return ReportTable::make([
            'customer' => ['Customer', 'text'], 'area' => ['Area', 'text'], 'rep' => ['Medical rep', 'text'], 'invoices' => ['Invoices', 'num'],
            'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'], 'value' => ['Sales at trade price', 'money'], 'gross' => ['Invoiced incl. taxes', 'money'],
        ], $rows);
    }

    /** The distributors' customer-wise files for the month (not direct customers' invoices). Alias: sl. */
    private function files(CarbonImmutable $period, array $filters)
    {
        return DB::table('sale_lines as sl')->whereDate('sl.period', $period)->whereNull('sl.invoice_id')
            ->when($filters['scope'] ?? null, fn ($q, $ids) => $q->whereIn('sl.distributor_id', $ids))
            ->when($filters['distributor'] ?? null, fn ($q, $id) => $q->where('sl.distributor_id', $id))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('sl.product_id', $id))
            ->when($filters['rep'] ?? null, fn ($q, $id) => $q->where(fn ($q) => $q->where('sl.credited_rep_id', $id)->orWhere(fn ($q) => $q->whereNull('sl.rep_source')->whereIn('sl.customer_id', DB::table('customer_medical_rep')->where('medical_rep_id', $id)->select('customer_id')))));
    }
}
