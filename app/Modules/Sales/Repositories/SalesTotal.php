<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Sales\Support\DistributorDiscount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The company's sales: direct-customer invoices plus the distributors' customer-wise files less the
 * 10% distributor discount. Invoices to distributors are not sales here: they move stock and add to
 * the distributor's balance, and are shown apart as "Shipped to distributors".
 */
class SalesTotal
{
    /**
     * The confirmed customer-wise files for the file months from the start of $from's month to $to.
     *
     * @return array{gross_tp: float, discount: float, value_tp: float, units: float, customers: int}
     */
    public function files(CarbonImmutable $from, CarbonImmutable $to, ?array $scope, array $filters = []): array
    {
        $row = DB::table('sale_lines')->whereNull('sale_lines.invoice_id')->whereNotNull('sale_lines.import_id')
            ->where('sale_lines.period', '>=', $from->startOfMonth()->toDateString())
            ->where('sale_lines.period', '<', $to->addDay()->toDateString())
            ->when($scope !== null, fn ($q) => $q->whereIn('sale_lines.distributor_id', $scope))
            ->when($filters['distributor'] ?? null, fn ($q, $id) => $q->where('sale_lines.distributor_id', $id))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('sale_lines.product_id', $id))
            ->selectRaw('COALESCE(SUM(sale_lines.value_tp), 0) AS gross_tp, COALESCE('.DistributorDiscount::sumSql().', 0) AS discount,
                COALESCE(SUM(sale_lines.units), 0) AS units, COUNT(DISTINCT sale_lines.customer_id) AS customers')
            ->first();
        $gross = round((float) $row->gross_tp, 2);
        $discount = round((float) $row->discount, 2);

        return ['gross_tp' => $gross, 'discount' => $discount, 'value_tp' => round($gross - $discount, 2), 'units' => (float) $row->units, 'customers' => (int) $row->customers];
    }

    /** Direct invoices plus files, column by column. Rows missing a column count it as zero. */
    public static function add(array $direct, array $files): array
    {
        return collect(['gross_tp', 'discount', 'value_tp'])
            ->mapWithKeys(fn ($key) => [$key => round((float) ($direct[$key] ?? 0) + (float) ($files[$key] ?? 0), 2)])->all();
    }
}
