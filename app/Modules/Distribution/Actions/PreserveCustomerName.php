<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\Customer;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;

/** Runs inside the account edit transaction, while the customer is locked. */
class PreserveCustomerName extends Action
{
    public function handle(Customer $customer, string $name, ?string $area): void
    {
        if ($customer->name === $name && $customer->area === $area) {
            return;
        }

        // Pre-migration documents have no snapshot. Never rewrite an earlier snapshot or financial fields.
        DB::table('invoices')->where('customer_id', $customer->id)->whereNull('bill_to_snapshot')
            ->update(['bill_to_snapshot' => $customer->billingLabel()]);

        if ($customer->name !== $name) {
            DB::table('customer_name_history')->insert([
                'customer_id' => $customer->id,
                'previous_name' => $customer->name,
                'new_name' => $name,
                'changed_by' => auth()->id(),
                'created_at' => now(),
            ]);
            $this->log('Corrected customer name', "Customer #{$customer->id}, distributor #{$customer->distributor_id}: {$customer->name} → {$name}");
        }
    }
}
