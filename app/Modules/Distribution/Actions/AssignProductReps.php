<?php

namespace App\Modules\Distribution\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignProductReps extends Action
{
    public function handle(Customer $customer, string $date, array $changes, User $actor): void
    {
        MonthLock::assertOpen($date, 'product assignments');
        $products = Product::where('is_active', true)->whereIn('id', array_keys($changes))->pluck('id')->flip();
        $ids = array_diff(array_values($changes), ['default']);
        $reps = MedicalRep::where('is_active', true)->whereIn('id', $ids)->pluck('id')->flip();
        $rows = [];
        foreach ($changes as $product => $rep) {
            if (! is_int($product) || ! $products->has($product) || ($rep !== 'default' && ! $reps->has($rep))) {
                throw ValidationException::withMessages(['changes' => 'Choose active products and medical reps.']);
            }
            $rows[] = [
                'customer_id' => $customer->id, 'product_id' => $product, 'starts_on' => $date,
                'medical_rep_id' => $rep === 'default' ? null : $rep, 'assigned_by' => $actor->id,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }

        $this->transaction(function () use ($customer, $date, $rows) {
            DB::table('customer_product_reps')->upsert($rows, ['customer_id', 'product_id', 'starts_on'], ['medical_rep_id', 'assigned_by', 'updated_at']);
            $this->log('Changed product reps', $customer->name.' from '.$date.' ('.count($rows).' products)');
        });
    }
}
