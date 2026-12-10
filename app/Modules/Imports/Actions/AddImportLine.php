<?php

namespace App\Modules\Imports\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Support\Actions\Action;
use DomainException;

/** Adds a line the machine missed to one customer of the file. */
class AddImportLine extends Action
{
    public function __construct(private readonly RecheckImportTotals $recheck) {}

    /** @param array{product_id: int, units: float, bonus: ?float, value: ?float} $data */
    public function handle(Import $import, int $customerIndex, array $data, User $user): ImportRow
    {
        RecheckImportTotals::ensureEditable($import);
        $customer = $import->customers[$customerIndex] ?? throw new DomainException('That customer is not in this file.');
        $product = Product::findOrFail($data['product_id']);

        $row = $this->transaction(function () use ($import, $customer, $product, $data, $user) {
            $row = $import->rows()->create([
                'customer_code' => $customer['code'] ?? null,
                'customer_name' => $customer['name'],
                'area' => $customer['area'] ?? null,
                'product_name' => $product->name,
                'product_id' => $product->id,
                'units' => (float) $data['units'],
                'bonus' => $data['bonus'] ?? null,
                'value' => $data['value'] ?? null,
                'as_read' => null,   // nothing was read: added by the operator
                'edited_by' => $user->id,
                'edited_at' => now(),
            ]);
            $this->recheck->handle($import);

            return $row;
        });

        $this->log('Added import line', "{$import->distributor->name}, {$import->period->format('F Y')}, {$customer['name']}: "
            .EditImportLine::describe($row->only(['units', 'bonus', 'value']), $product->name));

        return $row;
    }
}
