<?php

namespace App\Modules\Imports\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Support\Actions\Action;

/**
 * Corrects one line read from the PDF: its product, units, bonus or value. What the machine read is
 * kept the first time the line is changed, so the review page can show it next to the correction.
 */
class EditImportLine extends Action
{
    public function __construct(private readonly RecheckImportTotals $recheck) {}

    /** @param array{product_id: int, units: float, bonus: ?float, value: ?float} $data */
    public function handle(Import $import, ImportRow $row, array $data, User $user): void
    {
        RecheckImportTotals::ensureEditable($import);

        $before = $row->only(['product_id', 'units', 'bonus', 'value']);
        $after = ['product_id' => (int) $data['product_id'], 'units' => (float) $data['units'],
            'bonus' => $data['bonus'] ?? null, 'value' => $data['value'] ?? null];

        if ($after == $before) {
            return;
        }

        $read = $row->wasEdited() ? $row->as_read : $row->only(['product_id', 'product_name', 'units', 'bonus', 'value']);
        // Put back exactly as the machine read it: no longer a correction.
        $backToReading = $read !== null && $after == ['product_id' => (int) $read['product_id'], 'units' => (float) $read['units'],
            'bonus' => $read['bonus'] !== null ? (float) $read['bonus'] : null, 'value' => $read['value'] !== null ? (float) $read['value'] : null];

        $this->transaction(function () use ($import, $row, $after, $user, $read, $backToReading) {
            $row->update($after + ($backToReading
                ? ['as_read' => null, 'edited_by' => null, 'edited_at' => null]
                // The first correction keeps the reading; an added line has none to keep.
                : ['as_read' => $read, 'edited_by' => $user->id, 'edited_at' => now()]));
            $this->recheck->handle($import);
        });

        $product = Product::find($after['product_id'])?->name;
        $this->log('Corrected import line', "{$import->distributor->name}, {$import->period->format('F Y')}, {$row->customer_name}: "
            .self::describe($before, $row->product_name).' → '.self::describe($after, $product));
    }

    /** "Wiz-G Tab: 10 units, 2 bonus, Rs 4,080" for the activity log. */
    public static function describe(array $line, ?string $product): string
    {
        return ($product ?? 'no product').': '.fmt_num($line['units']).' units'
            .($line['bonus'] !== null ? ', '.fmt_num($line['bonus']).' bonus' : '')
            .($line['value'] !== null ? ', Rs '.fmt_num($line['value']) : '');
    }
}
