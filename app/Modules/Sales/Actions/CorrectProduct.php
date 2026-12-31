<?php

namespace App\Modules\Sales\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;

/**
 * Corrects a product from its Inventory row: its name and code, its starting stock (the opening entry every month's
 * balance is worked out from), and a physical count of its closing stock. A count that differs from the closing
 * worked out on the count day is saved as a "Stock count" adjustment for the difference. Only the fields given are changed.
 */
class CorrectProduct extends Action
{
    /** @param array{name?: string, code?: string, opening?: float, closing?: float, closing_was?: float} $data */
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

            // Only a count the user changed: the row also sends the closing it showed, unchanged.
            if (array_key_exists('closing', $data) && abs((float) $data['closing'] - (float) ($data['closing_was'] ?? $data['closing'])) > 0.001) {
                $changes[] = $this->count($product, (float) $data['closing'], $period);
            }
        });

        if ($changes) {
            $this->log('Corrected product', $product->name.': '.implode('; ', $changes));
        }
    }

    /** Records the difference between the counted and worked-out closing on the month's last day (today in this month). */
    private function count(Product $product, float $counted, CarbonImmutable $period): string
    {
        $day = $period->endOfMonth()->min(CarbonImmutable::today())->toDateString();
        // The count flows into every later month, so none of them may be closed.
        MonthLock::assertOpenFrom($day, 'the stock count');
        $closing = (float) StockMovement::where('product_id', $product->id)->whereDate('moved_on', '<=', $day)->sum('units');
        $difference = round($counted - $closing, 2);
        if ($difference == 0) {
            return 'stock count '.fmt_num($counted).' on '.CarbonImmutable::parse($day)->format('j M Y').' matches';
        }

        // A second count on the same day replaces the first one's adjustment instead of adding another.
        $adjustment = StockMovement::where('product_id', $product->id)->where('type', StockMovementType::Adjustment)
            ->whereDate('moved_on', $day)->where('note', 'Stock count')->first()
            ?? new StockMovement(['product_id' => $product->id, 'type' => StockMovementType::Adjustment, 'moved_on' => $day, 'note' => 'Stock count', 'units' => 0]);
        $adjustment->units = round((float) $adjustment->units + $difference, 2);
        $adjustment->units == 0 && $adjustment->exists ? $adjustment->delete() : $adjustment->save();

        return 'stock count on '.CarbonImmutable::parse($day)->format('j M Y').': closing '.fmt_num($closing).' → '.fmt_num($counted)
            .' ('.($difference > 0 ? '+' : '').fmt_num($difference).')';
    }
}
