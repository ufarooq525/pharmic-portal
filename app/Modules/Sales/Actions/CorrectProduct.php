<?php

namespace App\Modules\Sales\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Support\MonthLock;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;

/**
 * Corrects a product from its Inventory row: its name and code, and its starting stock (the opening
 * entry every month's balance is worked out from). Only the fields given are changed.
 */
class CorrectProduct extends Action
{
    /** @param array{name?: string, code?: string, opening?: float} $data */
    public function handle(Product $product, array $data, CarbonImmutable $period): void
    {
        $changes = [];

        $this->transaction(function () use ($product, $data, $period, &$changes) {
            $details = array_intersect_key($data, array_flip(['name', 'code']));
            foreach ($details as $field => $value) {
                if ((string) $product->{$field} !== (string) $value) {
                    $changes[] = "{$field} “{$product->{$field}}” → “{$value}”";
                }
            }
            $product->update($details);

            if (array_key_exists('opening', $data)) {
                // Starting stock flows into every month after it, so no closed month may follow it.
                MonthLock::assertOpenFrom(StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Opening)->min('moved_on') ?? $period, 'the starting stock');
                // The first opening entry: the same one the Inventory row shows.
                $opening = StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Opening)->orderBy('id')->first();
                $was = (float) ($opening->units ?? 0);

                if (! $opening) {
                    // A product with no starting stock yet starts on the same day as the others (else this month).
                    $day = StockMovement::where('type', StockMovementType::Opening)->min('moved_on') ?? $period->startOfMonth()->toDateString();
                    $opening = new StockMovement(['product_id' => $product->id, 'type' => StockMovementType::Opening, 'moved_on' => $day, 'note' => 'Starting stock']);
                }

                if (abs($was - (float) $data['opening']) > 0.001 || ! $opening->exists) {
                    $opening->units = (float) $data['opening'];
                    $opening->save();
                    $changes[] = 'starting stock '.fmt_num($was).' → '.fmt_num($data['opening']).' (from '.CarbonImmutable::parse($opening->moved_on)->format('j M Y').')';
                }
            }
        });

        if ($changes) {
            $this->log('Corrected product', $product->name.': '.implode('; ', $changes));
        }
    }
}
