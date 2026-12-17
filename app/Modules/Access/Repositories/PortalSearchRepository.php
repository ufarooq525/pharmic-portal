<?php

namespace App\Modules\Access\Repositories;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Customer;

class PortalSearchRepository
{
    /** Only return a link if the same user can open its destination. */
    public function find(User $user, string $term): array
    {
        $scope = $user->visibleDistributorIds();
        $pattern = '%'.$term.'%';
        $results = [];
        if ($user->can('customers.view')) {
            $matches = Customer::query()
                ->when($scope !== null, fn ($q) => $q->whereIn('distributor_id', $scope))
                ->with('distributor:id,name,is_direct')
                ->where(fn ($q) => $q->matchingName($pattern)->orWhereLike('code', $pattern))
                ->orderBy('name')->orderBy('id');
            // A common name in one channel should not crowd the other channel out of search.
            $customers = (clone $matches)->whereHas('distributor', fn ($q) => $q->where('is_direct', true))->limit(6)->get()
                ->concat($matches->whereHas('distributor', fn ($q) => $q->sendsFiles())->limit(6)->get());
            foreach ($customers as $customer) {
                $direct = $customer->distributor->is_direct;
                $results[] = [
                    'type' => $direct ? 'Direct customer' : 'Distributor customer',
                    'name' => $direct ? $customer->name : imported_name($customer->name),
                    'detail' => implode(' · ', array_filter([$direct ? null : $customer->distributor->name, $customer->area, $customer->code])),
                    'url' => route($direct ? 'customers.direct.index' : 'customers.distributor.index', ['focus' => $customer->id]),
                ];
            }
        }
        if ($user->can('invoices.view')) {
            $invoices = Invoice::query()
                ->when($scope !== null, fn ($q) => $q->whereIn('distributor_id', $scope))
                ->whereLike('number', $pattern)->latest('id')->limit(6)->get();
            foreach ($invoices as $invoice) {
                $month = $invoice->period->format('Y-m');
                $results[] = [
                    'type' => 'Invoice', 'name' => $invoice->number, 'detail' => $month,
                    'url' => route('invoices.index', ['period' => $month, 'search' => $invoice->number]).'#document-'.$invoice->id,
                ];
            }
        }
        if ($user->can('products.view') || $user->can('stock.view')) {
            $products = Product::where(fn ($q) => $q->whereLike('name', $pattern)->orWhereLike('code', $pattern))
                ->orderBy('name')->limit(6)->get();
            foreach ($products as $product) {
                $results[] = [
                    'type' => 'Product', 'name' => $product->name, 'detail' => $product->code,
                    'url' => $user->can('products.view')
                        ? route('products.index', ['focus' => $product->id])
                        : route('inventory.card', $product),
                ];
            }
        }

        return $results;
    }
}
