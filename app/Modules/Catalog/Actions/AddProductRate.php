<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductRate;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;

/**
 * A price or tax change is stored as a new dated rate. Months before the date keep their old
 * rates, and confirmed sales keep the rates they were posted with.
 */
class AddProductRate extends Action
{
    public function handle(Product $product, array $rate): ProductRate
    {
        MonthLock::assertOpen($rate['effective_from'], 'a rate starting in it');
        // Forms without these fields (the row editor, a new product) keep the salesman rate and target in force on that date.
        $current = $product->rateOn(CarbonImmutable::parse($rate['effective_from']));
        if (! array_key_exists('salesman_per_pack', $rate)) {
            $rate['salesman_per_pack'] = $current?->salesman_per_pack;
        }
        if (! array_key_exists('target_packs', $rate)) {
            $rate += ['target_packs' => $current?->target_packs, 'target_amount' => $current?->target_amount];
        }
        // The date cast may store midnight on SQLite, while MySQL DATE stores just the day.
        $saved = $product->rates()->whereDate('effective_from', CarbonImmutable::parse($rate['effective_from']))
            ->updateOrCreate([], $rate);
        $this->log('Changed rates', "{$product->name} from {$rate['effective_from']}: ST {$rate['sales_tax_rate']}%, WHT {$rate['withholding_tax_rate']}%, TP {$rate['trade_price']}, Ex-FP {$rate['exfp_price']}, cost {$rate['cost_price']}, salesman per pack ".($rate['salesman_per_pack'] ?? 'none').($rate['target_packs'] ? ", target {$rate['target_packs']} boxes = Rs {$rate['target_amount']}" : ''));

        return $saved;
    }
}
