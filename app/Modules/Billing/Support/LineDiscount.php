<?php

namespace App\Modules\Billing\Support;

/** The % to print beside a TP discount total: the lines' one shared %, or none when they differ. */
class LineDiscount
{
    /** @param  iterable<array|object>  $lines  lines without their own % (older documents) use $fallback */
    public static function shared(iterable $lines, float $fallback): ?float
    {
        $rates = [];
        foreach ($lines as $line) {
            $rate = is_array($line) ? ($line['discount_percent'] ?? null) : ($line->discount_percent ?? null);
            $rates[(string) (float) ($rate ?? $fallback)] = true;
        }

        return count($rates) === 1 ? (float) array_key_first($rates) : null;
    }
}
