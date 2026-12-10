<?php

namespace App\Modules\Imports\Actions;

use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Support\Actions\Action;

/**
 * Removes a line that is not really in the file (misread). The line as read stays in the activity
 * log, and the PDF itself is untouched, so it can always be added back.
 */
class RemoveImportLine extends Action
{
    public function __construct(private readonly RecheckImportTotals $recheck) {}

    public function handle(Import $import, ImportRow $row): void
    {
        RecheckImportTotals::ensureEditable($import);
        $was = EditImportLine::describe($row->only(['units', 'bonus', 'value']), $row->product?->name ?? $row->product_name);

        $this->transaction(function () use ($import, $row) {
            $row->delete();
            $this->recheck->handle($import);
        });

        $this->log('Removed import line', "{$import->distributor->name}, {$import->period->format('F Y')}, {$row->customer_name}: {$was}"
            .($row->source_text ? " (page {$row->source_page}: {$row->source_text})" : ' (added by hand)'));
    }
}
