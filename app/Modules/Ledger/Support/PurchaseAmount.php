<?php

namespace App\Modules\Ledger\Support;

final class PurchaseAmount
{
    public static function valid(float $units, ?float $rate): bool
    {
        return $rate !== null && $units > 0 && $units <= 1000000 && $rate >= 0 && $rate <= 9999999999.99
            && round($units, 2) === $units && round($rate, 2) === $rate;
    }

    /** Split whole packs from hundredths so intermediate products fit in 64 bits. */
    public static function paisa(float $units, float $rate): int
    {
        $quantity = (int) round($units * 100);
        $price = (int) round($rate * 100);

        return intdiv($quantity, 100) * $price + intdiv(($quantity % 100) * $price + 50, 100);
    }
}
