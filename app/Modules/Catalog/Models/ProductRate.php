<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

class ProductRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'retail_price' => 'float', 'pack_incentive' => 'float', 'salesman_per_pack' => 'float', 'exfp_price' => 'float', 'trade_price' => 'float', 'cost_price' => 'float',
            'sales_tax_rate' => 'float', 'withholding_tax_rate' => 'float', 'incentive_rate' => 'float',
            'target_packs' => 'integer', 'target_amount' => 'float',
        ];
    }

    /** A monthly target is set only when both the boxes and the amount are filled in. */
    public function hasTarget(): bool
    {
        return $this->target_packs > 0 && $this->target_amount > 0;
    }

    /** Gross profit per pack: trade price (DP) less cost, the same rule as the profit reports. */
    public function profitPerPack(): ?float
    {
        return $this->trade_price > 0 && $this->cost_price > 0
            ? round($this->trade_price - $this->cost_price, 2)
            : null;
    }

    /** Bonus units by scheme, pro rata: 10+2 gives 1 free on 5 units. Returns earn nothing. */
    public function schemeBonus(float $units): int
    {
        return $units > 0 && $this->bonus_buy > 0 ? (int) floor($units * $this->bonus_free / $this->bonus_buy) : 0;
    }
}
