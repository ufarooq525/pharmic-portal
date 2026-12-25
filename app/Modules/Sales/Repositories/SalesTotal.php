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
     * Gross profit on these sales is the net TP (after the 10%) less the billed packs at the cost
     * copied in at confirm. Bonus cost stays separate, as for invoices.
     *
     * @return array{gross_tp: float, discount: float, value_tp: float, units: float, customers: int, cost: float, flagged: int, profit: ?float, margin: ?float}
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
                COALESCE(SUM(sale_lines.units), 0) AS units, COUNT(DISTINCT sale_lines.customer_id) AS customers,
                COALESCE(SUM(sale_lines.units * sale_lines.cost_price), 0) AS cost,
                COALESCE(SUM(CASE WHEN sale_lines.units <> 0 AND COALESCE(sale_lines.cost_price, 0) <= 0 THEN 1 ELSE 0 END), 0) AS flagged')
            ->first();
        $gross = round((float) $row->gross_tp, 2);
        $discount = round((float) $row->discount, 2);

        $net = round($gross - $discount, 2);
        $cost = round((float) $row->cost, 2);
        $flagged = (int) $row->flagged;
        $profit = $flagged ? null : round($net - $cost, 2);

        return [
            'gross_tp' => $gross, 'discount' => $discount, 'value_tp' => $net, 'units' => (float) $row->units, 'customers' => (int) $row->customers,
            'cost' => $cost, 'flagged' => $flagged, 'profit' => $profit,
            'margin' => $profit !== null && $net > 0 ? round($profit / $net * 100, 2) : null,
        ];
    }

    /**
     * Direct-invoice profit (billed packs at Ex-FP less cost) plus file profit (net TP less cost).
     * The margin divides that profit by what it was measured on: direct Ex-FP plus file net TP.
     */
    public static function profit(array $direct, array $files): array
    {
        $flagged = (int) ($direct['flagged'] ?? 0) + (int) $files['flagged'];
        $basis = (float) ($direct['value_exfp'] ?? 0) + $files['value_tp'];
        $profit = $flagged ? null : round((float) ($direct['profit'] ?? 0) + (float) $files['profit'], 2);

        return [
            'value_tp' => round((float) ($direct['value_tp'] ?? 0) + $files['value_tp'], 2),
            'cost' => round((float) ($direct['cost'] ?? 0) + $files['cost'], 2),
            'flagged' => $flagged, 'profit' => $profit,
            'margin' => $profit !== null && $basis > 0 ? round($profit / $basis * 100, 2) : null,
        ];
    }

    /** Direct invoices plus files, column by column. Rows missing a column count it as zero. */
    public static function add(array $direct, array $files): array
    {
        return collect(['gross_tp', 'discount', 'value_tp'])
            ->mapWithKeys(fn ($key) => [$key => round((float) ($direct[$key] ?? 0) + (float) ($files[$key] ?? 0), 2)])->all();
    }
}
