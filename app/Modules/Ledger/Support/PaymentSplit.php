<?php

namespace App\Modules\Ledger\Support;

use Brick\Math\BigInteger;

final class PaymentSplit
{
    public static function paisa(float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /** Split integer paisa by remaining share. Key 0 represents unassigned products.
     * Break equal remainders by ascending rep ID. Products can exceed native integer precision.
     *
     * @param  array<int,int>  $balances
     * @return array<int,int>
     */
    public static function shares(int $amount, array $balances): array
    {
        $total = array_sum($balances);
        $shares = $remainders = [];
        foreach ($balances as $rep => $balance) {
            if ($balance <= 0) {
                continue;
            }
            [$whole,$remainder] = BigInteger::of($amount)->multipliedBy($balance)->quotientAndRemainder($total);
            $shares[$rep] = $whole->toInt();
            $remainders[$rep] = $remainder->toInt();
        }
        $left = $amount - array_sum($shares);
        uksort($remainders, fn ($a, $b) => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
        foreach (array_slice(array_keys($remainders), 0, $left) as $rep) {
            $shares[$rep]++;
        }

        return array_filter($shares);
    }
}
