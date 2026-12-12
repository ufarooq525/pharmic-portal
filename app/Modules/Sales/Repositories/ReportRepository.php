<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Payroll\Repositories\IncentiveRepository;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Enums\ReportType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Every report returns the same shape, so one Blade view and one CSV export serve them all:
 *   columns: [key => [label, kind]]   kind: text | num | money | pct
 *   rows:    list of [key => value]
 *   totals:  [key => value] (only for summable columns)
 */
class ReportRepository
{
    public function __construct(
        private readonly IncentiveRepository $incentives,
        private readonly InvoiceLineRepository $invoiceLines,
    ) {}

    /** @param  array{distributor?: ?int, product?: ?int, rep?: ?int, scope?: ?list<int>}  $filters */
    public function build(ReportType $type, CarbonImmutable $period, array $filters): array
    {
        $lines = SaleLine::query()->whereDate('sale_lines.period', $period)
            ->when($filters['scope'] ?? null, fn (Builder $q, $ids) => $q->whereIn('sale_lines.distributor_id', $ids))
            ->when($filters['distributor'] ?? null, fn (Builder $q, $id) => $q->where('sale_lines.distributor_id', $id))
            ->when($filters['product'] ?? null, fn (Builder $q, $id) => $q->where('sale_lines.product_id', $id))
            ->when($filters['rep'] ?? null, fn (Builder $q, $id) => $q->whereHas('customer.medicalReps', fn ($r) => $r->whereKey($id)));

        // Sales, bonus, tax and incentive come from the company's own invoices (stock leaving its system).
        // Customer-wise comes from the distributors' files, to check their figures against.
        $invoiced = fn () => $this->invoiceLines->sold($period, filters: $filters);

        return match ($type) {
            ReportType::Sales => $this->sales($invoiced()),
            ReportType::Customers => $this->customers($lines),
            ReportType::Bonus => $this->bonus($invoiced()),
            ReportType::Incentive => $this->incentive($period, $filters),
            ReportType::Taxes => $this->taxes($invoiced()),
        };
    }

    /** Per product, from the month's invoices less returns and credit notes. */
    private function sales(QueryBuilder $lines): array
    {
        $rows = $lines->join('products', 'products.id', '=', 'il.product_id')
            ->selectRaw('products.name AS product, SUM(il.units) AS units, SUM(il.bonus) AS bonus,
                SUM(il.units * il.exfp_price) AS value_exfp, SUM(il.value) AS value_tp,
                SUM(il.units * il.cost_price) AS cost, SUM(il.units * il.exfp_price - il.units * il.cost_price) AS profit')
            ->groupBy('products.id', 'products.name')->orderByDesc('value_exfp')->get()
            ->map(fn ($r) => (array) $r + ['margin' => $r->value_exfp > 0 ? $r->profit / $r->value_exfp * 100 : null]);

        return $this->shape([
            'product' => ['Product', 'text'], 'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'], 'value_exfp' => ['Value Ex-FP', 'money'],
            'value_tp' => ['Value TP', 'money'], 'cost' => ['Cost', 'money'], 'profit' => ['Profit', 'money'], 'margin' => ['Margin', 'pct'],
        ], $rows, ['margin' => fn ($t) => $t['value_exfp'] > 0 ? $t['profit'] / $t['value_exfp'] * 100 : null]);
    }

    /** Per customer, from the distributors' confirmed files: to verify against what they report. */
    private function customers(Builder $lines): array
    {
        $rows = $lines->join('customers', 'customers.id', '=', 'sale_lines.customer_id')
            ->join('distributors', 'distributors.id', '=', 'sale_lines.distributor_id')->toBase()
            ->selectRaw('distributors.name AS distributor, customers.name AS customer, customers.area, customers.code,
                SUM(sale_lines.units) AS units, SUM(sale_lines.bonus_units) AS bonus, SUM(sale_lines.value_tp) AS value_tp,
                SUM(sale_lines.sales_tax) AS sales_tax, SUM(sale_lines.withholding_tax) AS withholding_tax')
            ->groupBy('customers.id', 'distributors.name', 'customers.name', 'customers.area', 'customers.code')->orderByDesc('value_tp')->get()
            ->map(fn ($r) => (array) $r);

        return $this->shape([
            'distributor' => ['Distributor', 'text'], 'customer' => ['Customer', 'text'], 'area' => ['Area', 'text'], 'code' => ['Code', 'text'],
            'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'], 'value_tp' => ['Value TP', 'money'],
            'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'],
        ], $rows);
    }

    /** Every invoice line with bonus units: who it went to, on which invoice, and what it cost. */
    private function bonus(QueryBuilder $lines): array
    {
        $rows = $lines->where('il.bonus', '!=', 0)
            ->join('distributors as d', 'd.id', '=', 'i.distributor_id')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->selectRaw('COALESCE(c.name, d.name) AS billed_to, i.number AS invoice, il.product_name AS product, il.units, il.bonus,
                il.bonus * il.cost_price AS cost, il.bonus * il.exfp_price AS value_exfp')
            ->orderBy('i.issued_on')->orderBy('i.number')->get()
            ->map(fn ($r) => (array) $r);

        return $this->shape([
            'billed_to' => ['Billed to', 'text'], 'invoice' => ['Invoice', 'text'], 'product' => ['Product', 'text'], 'units' => ['Units', 'num'],
            'bonus' => ['Bonus units', 'num'], 'cost' => ['Bonus at cost', 'money'], 'value_exfp' => ['Bonus at Ex-FP', 'money'],
        ], $rows);
    }

    /** Incentive per medical rep from the month's invoices (not the distributors' files); invoices with no rep shown separately. */
    private function incentive(CarbonImmutable $period, array $filters): array
    {
        $byRep = $this->incentives->byRep($period, $filters);
        $rows = MedicalRep::with('territory:id,name')->findMany($byRep->keys())->sortByDesc(fn ($m) => $byRep[$m->id]->incentive)
            ->map(fn ($m) => ['rep' => $m->name, 'territory' => $m->territory->name] + (array) $byRep[$m->id])->values();

        if (! ($filters['rep'] ?? null)) {
            $none = $this->incentives->unassigned($period, $filters);
            if ((float) $none->units != 0 || (int) $none->invoices > 0) {
                $rows->push(['rep' => 'No medical rep chosen', 'territory' => '–'] + (array) $none);
            }
        }

        return $this->shape([
            'rep' => ['Medical rep', 'text'], 'territory' => ['Territory', 'text'], 'invoices' => ['Invoices', 'num'], 'units' => ['Units invoiced', 'num'],
            'sales' => ['Sales invoiced (Ex-FP)', 'money'], 'incentive' => ['Incentive', 'money'],
        ], $rows->map(fn ($r) => array_diff_key($r, ['medical_rep_id' => true])));
    }

    /** Sales tax and WHT charged on the month's invoices, by product and rate. */
    private function taxes(QueryBuilder $lines): array
    {
        $rows = $lines->join('products', 'products.id', '=', 'il.product_id')
            ->selectRaw('products.name AS product, il.sales_tax_rate, il.withholding_tax_rate,
                SUM(il.value) AS value_tp, SUM(il.sales_tax) AS sales_tax, SUM(il.withholding_tax) AS withholding_tax, SUM(il.total) AS gross')
            ->groupBy('products.id', 'products.name', 'il.sales_tax_rate', 'il.withholding_tax_rate')->orderBy('products.name')->get()
            ->map(fn ($r) => (array) $r);

        return $this->shape([
            'product' => ['Product', 'text'], 'sales_tax_rate' => ['Sales tax %', 'pct'], 'withholding_tax_rate' => ['WHT %', 'pct'],
            'value_tp' => ['Taxable value (TP)', 'money'], 'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'], 'gross' => ['Value incl. taxes', 'money'],
        ], $rows, ['sales_tax_rate' => fn () => null, 'withholding_tax_rate' => fn () => null]);
    }

    private function shape(array $columns, $rows, array $override = []): array
    {
        $rows = collect($rows)->values();
        $totals = [];

        foreach ($columns as $key => [, $kind]) {
            $totals[$key] = in_array($kind, ['num', 'money'], true) ? $rows->sum(fn ($r) => (float) ($r[$key] ?? 0)) : null;
        }

        foreach ($override as $key => $fn) {
            $totals[$key] = $fn($totals);
        }

        return ['columns' => $columns, 'rows' => $rows->all(), 'totals' => $totals];
    }
}
