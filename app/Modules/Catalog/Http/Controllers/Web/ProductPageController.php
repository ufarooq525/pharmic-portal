<?php

namespace App\Modules\Catalog\Http\Controllers\Web;

use App\Modules\Catalog\Actions\AddProductRate;
use App\Modules\Catalog\Actions\CreateProduct;
use App\Modules\Catalog\Actions\SetPackDefault;
use App\Modules\Catalog\Http\Requests\StorePackDefaultRequest;
use App\Modules\Catalog\Http\Requests\StoreProductRateRequest;
use App\Modules\Catalog\Http\Requests\StoreProductRequest;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\PackRateRepository;
use App\Modules\Catalog\Repositories\ProductRepository;
use App\Support\Paginate;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductPageController
{
    public function index(Request $request, ProductRepository $products, PackRateRepository $packRates): View
    {
        return view('catalog::products', [
            'period' => $period = Period::fromRequest($request),
            'packDefault' => $packRates->defaultOn($period->endOfMonth()),
            'products' => $list = $products->withRates(),
            'productsPage' => Paginate::collection($request->integer('focus') ? $list->where('id', $request->integer('focus')) : $list, 25),
            'canEdit' => $request->user()->can('products.rates'),
            'editing' => $request->integer('edit') ?: null,
            // Prices and taxes editable in the rows, saved as the rate from the 1st of the month shown.
            'editRows' => $request->user()->can('products.rates') && $request->boolean('edit_rows'),
        ]);
    }

    public function store(StoreProductRequest $request, CreateProduct $create): RedirectResponse
    {
        $product = $create->handle($request->validated(), Period::fromRequest($request));

        return redirect()->route('products.index', ['period' => $request->query('period')])
            ->with('status', "{$product->name} added. It can be invoiced from ".CarbonImmutable::parse($request->validated('effective_from'))->format('j M Y').'.');
    }

    public function storePackDefault(StorePackDefaultRequest $request, SetPackDefault $save): RedirectResponse
    {
        $save->handle($request->validated('effective_from'), (float) $request->validated('amount'));

        return back()->with('status', 'Default pack incentive saved. Percentage payroll is unchanged.');
    }

    public function storeRate(StoreProductRateRequest $request, Product $product, AddProductRate $add): RedirectResponse
    {
        $rate = $add->handle($product, $request->validated());

        // Back to where the rate was changed (Products, or the Inventory drawer).
        return redirect()->back(302, [], route('products.index', ['period' => $request->query('period')]))
            ->with('status', "{$product->name}: new rates apply from ".$rate->effective_from->format('j M Y').'.');
    }
}
