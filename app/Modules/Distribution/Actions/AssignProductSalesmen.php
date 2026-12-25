<?php

namespace App\Modules\Distribution\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Repositories\ProductSalesmanRepository;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignProductSalesmen extends Action
{
    public function __construct(private readonly ProductSalesmanRepository $salesmen) {}

    /** @param array<int, int|string> $changes product id => salesman user id, or 'default' for none */
    public function handle(Customer $customer, string $date, array $changes, User $actor): void
    {
        MonthLock::assertOpen($date, 'salesman assignments');
        $products = Product::where('is_active', true)->whereIn('id', array_keys($changes))->pluck('id')->flip();
        $salesmen = $this->salesmen->active()->pluck('id')->flip();
        $rows = [];
        foreach ($changes as $product => $salesman) {
            if (! is_int($product) || ! $products->has($product) || ($salesman !== 'default' && ! $salesmen->has((int) $salesman))) {
                throw ValidationException::withMessages(['changes' => 'Choose active products and salesmen.']);
            }
            $rows[] = [
                'customer_id' => $customer->id, 'product_id' => $product, 'starts_on' => $date,
                'user_id' => $salesman === 'default' ? null : (int) $salesman, 'assigned_by' => $actor->id,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }

        $this->transaction(function () use ($customer, $date, $rows) {
            DB::table('customer_product_salesmen')->upsert($rows, ['customer_id', 'product_id', 'starts_on'], ['user_id', 'assigned_by', 'updated_at']);
            $this->log('Changed product salesmen', $customer->name.' from '.$date.' ('.count($rows).' products)');
        });
    }
}
