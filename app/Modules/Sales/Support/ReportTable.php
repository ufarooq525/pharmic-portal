<?php

namespace App\Modules\Sales\Support;

/**
 * A report table: columns (key => [label, kind]), rows and a totals row. Number and money columns
 * are summed; $override replaces a total that is not a plain sum (a margin, a rate).
 */
final class ReportTable
{
    /**
     * @param  array<string, array{0: string, 1: string}>  $columns  kind: text, num, money or pct
     * @param  iterable<array<string, mixed>>  $rows
     * @param  array<string, callable(array): mixed>  $override
     * @return array{columns: array, rows: list<array>, totals: array}
     */
    public static function make(array $columns, iterable $rows, array $override = []): array
    {
        $rows = collect($rows)->values();
        $totals = [];

        foreach ($columns as $key => [, $kind]) {
            $totals[$key] = in_array($kind, ['num', 'money', 'diff'], true) ? $rows->sum(fn ($r) => (float) ($r[$key] ?? 0)) : null;
        }

        foreach ($override as $key => $fn) {
            $totals[$key] = $fn($totals);
        }

        return ['columns' => $columns, 'rows' => $rows->all(), 'totals' => $totals];
    }
}
