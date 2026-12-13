<?php

namespace App\Modules\Ledger\Enums;

use App\Support\Enums\HasOptions;

/**
 * What a credit in an account's ledger is: money received, or a claim settled against the balance
 * (a discount or a bonus the distributor claims back, as in their own books).
 */
enum PaymentType: string
{
    use HasOptions;

    case Payment = 'payment';
    case DiscountClaim = 'discount_claim';
    case BonusClaim = 'bonus_claim';

    public function label(): string
    {
        return match ($this) {
            self::Payment => 'Payment',
            self::DiscountClaim => 'Discount claim',
            self::BonusClaim => 'Bonus claim',
        };
    }

    /** Chip colour in the statement. */
    public function tone(): string
    {
        return $this === self::Payment ? 'ok' : 'info';
    }
}
