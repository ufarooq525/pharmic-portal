<?php

namespace App\Modules\Sales\Support;

/** Reporting only. Keep the signed file value, taxes and receivables intact. */
final class DistributorDiscount
{
    public const PERCENT = 10;

    public static function amount(float $gross): float
    {
        return round($gross * self::PERCENT / 100, 2);
    }

    /** Round each sale to paisa before grouping, including negative returns. */
    public static function sumSql(string $table = 'sale_lines'): string
    {
        return "SUM(CASE WHEN {$table}.import_id IS NULL THEN 0 ELSE ROUND(ROUND({$table}.value_tp * 100, 0) * ".self::PERCENT.' / 100.0, 0) END) / 100.0';
    }
}
