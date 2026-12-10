<?php

namespace App\Modules\Sales\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/**
 * Go-live stock from a CSV: each product's units on the go-live date. A listed product's starting
 * stock is replaced (0 clears it); a blank row leaves the product as it is. Any bad row rejects the file.
 */
class SetStartingStock extends Action
{
    /** @return array{changed: int, units: float} */
    public function handle(UploadedFile $file, CarbonImmutable $startsOn): array
    {
        $rows = Csv::read($file, ['product' => ['product', 'product_code', 'code'], 'name' => ['product_name', 'name'], 'units' => ['units', 'quantity', 'qty', 'stock']], '“product, product_name, units”');
        $products = Product::get(['id', 'code', 'name']);
        $find = fn (string $v) => $v === '' ? null : $products->first(fn ($p) => strcasecmp($p->code, $v) === 0 || strcasecmp($p->name, $v) === 0);

        $set = $errors = [];
        foreach ($rows as ['row' => $row, 'values' => $v]) {
            if ($v['units'] === '') {
                continue;
            }
            $product = $find($v['product']) ?? $find($v['name']);
            $units = Csv::number($v['units']);

            match (true) {
                $product === null => $errors[] = "Row {$row}: no product “".($v['product'] ?: $v['name'])."”.",
                $units === null || $units < 0 => $errors[] = "Row {$row}: units “{$v['units']}” is not zero or a positive number.",
                isset($set[$product->id]) => $errors[] = "Row {$row}: {$product->name} appears twice.",
                default => $set[$product->id] = $units,
            };
        }
        Csv::failIf($errors);

        // Starting stock flows into every month after it: none of those may be closed.
        $earliest = StockMovement::where('type', StockMovementType::Opening)->whereIn('product_id', array_keys($set))->min('moved_on');
        MonthLock::assertOpenFrom(min(array_filter([$earliest, $startsOn->toDateString()])), 'the starting stock');

        $changed = 0;
        $this->transaction(function () use ($set, $startsOn, &$changed) {
            $current = StockMovement::where('type', StockMovementType::Opening)->whereIn('product_id', array_keys($set))
                ->get(['id', 'product_id', 'units', 'moved_on'])->groupBy('product_id');

            foreach ($set as $productId => $units) {
                $was = $current->get($productId);
                $same = $was?->count() === 1 && abs((float) $was->first()->units - $units) < 0.001 && $was->first()->moved_on->toDateString() === $startsOn->toDateString();
                if ($same || (! $was && $units == 0.0)) {
                    continue;
                }
                StockMovement::where('type', StockMovementType::Opening)->where('product_id', $productId)->delete();
                if ($units > 0) {
                    StockMovement::create(['product_id' => $productId, 'type' => StockMovementType::Opening, 'moved_on' => $startsOn->toDateString(), 'units' => $units, 'note' => 'Starting stock']);
                }
                $changed++;
            }
        });

        $units = array_sum($set);
        if ($changed) {
            $this->log('Set starting stock', $changed.' '.str('product')->plural($changed).' changed, from '.$startsOn->format('j M Y').'; the file lists '.fmt_num($units).' units.');
        }

        return ['changed' => $changed, 'units' => $units];
    }
}
