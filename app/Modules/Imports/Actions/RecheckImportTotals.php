<?php

namespace App\Modules\Imports\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Sales\Support\MonthLock;
use App\Modules\Imports\Enums\ImportStatus;
use Carbon\CarbonImmutable;
use App\Modules\Imports\Models\Import;
use App\Support\Actions\Action;
use DomainException;

/**
 * After a correction: the lines read are added up again and compared with the grand total printed in
 * the file, the same rule as on upload. All checks passing makes the file confirmable; a total that no
 * longer matches blocks it.
 */
class RecheckImportTotals extends Action
{
    public function handle(Import $import): Import
    {
        $rows = $import->rows()->get(['product_id', 'units', 'value', 'edited_at']);
        $units = round((float) $rows->sum('units'), 2);
        $value = null;

        // A file that prints values: a line left without one (added, or its value cleared) counts at the
        // month's trade price, as the review shows it. A file that prints none is checked on units only.
        if ($rows->contains(fn ($r) => $r->value !== null)) {
            $period = CarbonImmutable::parse($import->period)->endOfMonth();
            $products = Product::with('rates')->findMany($rows->whereNull('value')->pluck('product_id')->filter()->unique())->keyBy('id');
            $value = round((float) $rows->sum(fn ($r) => $r->value
                ?? (($rate = $products->get($r->product_id)?->rateOn($period)) ? $r->units * $rate->trade_price : 0)), 2);
        }
        $corrections = $rows->whereNotNull('edited_at')->count();

        $unitsOk = $import->file_units !== null && abs((float) $import->file_units - $units) <= 0.01;
        $valueOk = $value === null || $import->file_value === null || abs((float) $import->file_value - $value) < 1;
        $after = $corrections ? ' (after '.$corrections.' '.str('correction')->plural($corrections).')' : '';

        $check = ['key' => 'totals', 'ok' => $unitsOk && $valueOk, 'message' => match (true) {
            $unitsOk && $valueOk => 'Units and value match the grand total printed in the file'.$after.'.',
            $import->file_units === null => 'The file’s grand total could not be read, so the lines cannot be checked against it.',
            ! $unitsOk => 'The lines add up to '.fmt_num($units).' units but the file’s grand total says '.fmt_num($import->file_units).$after.'.',
            default => 'The lines add up to Rs '.fmt_num($value).' but the file’s grand total says Rs '.fmt_num($import->file_value).$after.'.',
        }];

        $checks = collect($import->checks)->map(fn ($c) => $c['key'] === 'totals' ? $check : $c)->values()->all();

        $import->update([
            'parsed_units' => $units,
            'parsed_value' => $value,
            'checks' => $checks,
            'status' => collect($checks)->every('ok') ? ImportStatus::NeedsReview : ImportStatus::Blocked,
        ]);

        return $import;
    }

    /** Corrections are made before confirming; a confirmed file is reverted first. */
    public static function ensureEditable(Import $import): void
    {
        MonthLock::assertOpen($import->period, 'this file');
        if ($import->isConfirmed()) {
            throw new DomainException('This file is already confirmed. Revert it first to correct what was read, then confirm it again.');
        }
    }
}
