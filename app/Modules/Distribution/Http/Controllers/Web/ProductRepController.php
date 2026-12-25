<?php

namespace App\Modules\Distribution\Http\Controllers\Web;

use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Actions\AssignProductReps;
use App\Modules\Distribution\Actions\AssignProductSalesmen;
use App\Modules\Distribution\Http\Requests\AssignProductRepsRequest;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Distribution\Repositories\ProductSalesmanRepository;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductRepController
{
    public function edit(Request $request, Customer $customer, ProductRepository $products, MedicalRepRepository $reps, ProductRepRepository $assignments): View
    {
        abort_unless($request->user()->canSeeDistributor($customer->distributor_id), 403);

        return view('distribution::product-reps', [
            'customer' => $customer,
            'products' => $products->active(['id', 'name']),
            'reps' => $reps->active(),
            'history' => $assignments->history($customer->id),
            'period' => Period::fromRequest($request),
            'salesmen' => false,
        ]);
    }

    /** The same page, choosing the salesman credited for each product. */
    public function editSalesmen(Request $request, Customer $customer, ProductRepository $products, ProductSalesmanRepository $salesmen): View
    {
        abort_unless($request->user()->canSeeDistributor($customer->distributor_id), 403);

        return view('distribution::product-reps', [
            'customer' => $customer,
            'products' => $products->active(['id', 'name']),
            'reps' => $salesmen->active(),
            'history' => $salesmen->history($customer->id),
            'period' => Period::fromRequest($request),
            'salesmen' => true,
        ]);
    }

    public function updateSalesmen(AssignProductRepsRequest $request, Customer $customer, AssignProductSalesmen $assign): RedirectResponse
    {
        $assign->handle($customer, $request->validated('starts_on'), $request->validated('changes'), $request->user());

        return back()->with('status', 'Product salesmen saved for '.$customer->name.'.');
    }

    public function update(AssignProductRepsRequest $request, Customer $customer, AssignProductReps $assign): RedirectResponse
    {
        $assign->handle($customer, $request->validated('starts_on'), $request->validated('changes'), $request->user());

        return back()->with('status', 'Product reps saved for '.$customer->name.'. Posted sales are unchanged.');
    }
}
