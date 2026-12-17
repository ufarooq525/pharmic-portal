<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\Customer;
use App\Support\Actions\Action;
use DomainException;

class RenameImportedCustomer extends Action
{
    public function handle(Customer $customer, string $name): void
    {
        $this->transaction(function () use ($customer, $name) {
            $record = Customer::where('distributor_id', $customer->distributor_id)
                ->whereHas('distributor', fn ($q) => $q->sendsFiles())->lockForUpdate()->findOrFail($customer->id);

            if ($record->name === $name) {
                return;
            }

            if (Customer::where('distributor_id', $record->distributor_id)->whereKeyNot($record->id)
                ->where('name', $name)->where('area', $record->area)->exists()) {
                throw new DomainException('This distributor already has a customer with that name and area. Check the customer codes before correcting the name.');
            }

            PreserveCustomerName::run($record, $name, $record->area);
            // The PDF code or original name/area key must still match next month.
            $record->update(['name' => $name]);
        });
    }
}
