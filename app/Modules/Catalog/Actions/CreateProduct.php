<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Actions\CorrectProduct;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;

/**
 * Adds a product with its first rate (prices, taxes, incentive, bonus scheme) and, when given, its
 * starting stock on the same day as the other products' starting stock. One transaction.
 */
class CreateProduct extends Action
{
    public function __construct(private readonly AddProductRate $addRate, private readonly CorrectProduct $correct) {}

    public function handle(array $data, CarbonImmutable $period): Product
    {
        $product = $this->transaction(function () use ($data, $period) {
            $product = Product::create(['name' => $data['name'], 'code' => $data['code'], 'is_active' => true]);
            $this->addRate->handle($product, array_intersect_key($data, array_flip([
                'effective_from', 'pack_incentive', 'retail_price', 'exfp_price', 'trade_price', 'cost_price', 'sales_tax_rate', 'withholding_tax_rate', 'incentive_rate', 'bonus_buy', 'bonus_free',
            ])));
            if (filled($data['opening'] ?? null) && (float) $data['opening'] > 0) {
                $this->correct->handle($product, ['opening' => (float) $data['opening']], $period);
            }

            return $product;
        });

        $this->log('Added product', "{$product->name} ({$product->code}), TP {$data['trade_price']} from {$data['effective_from']}");

        return $product;
    }
}
