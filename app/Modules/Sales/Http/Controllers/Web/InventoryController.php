<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Ledger\Models\SupplierAccount;
use App\Modules\Sales\Actions\CorrectProduct;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Http\Requests\CorrectProductRequest;
use App\Modules\Sales\Http\Requests\SalesOverviewRequest;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Repositories\DistributorStockRepository;
use App\Modules\Sales\Repositories\InventoryRepository;
use App\Modules\Sales\Repositories\StockBatches;
use App\Modules\Sales\Repositories\StockReceiptRepository;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Period;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController
{
    public function index(Request $request, InventoryRepository $inventory, ProductRepository $products, DistributorRepository $distributors, DistributorStockRepository $distributorStock, StockBatches $batches): View
    {
        $period = Period::fromRequest($request);
        if ($request->boolean('batches')) {
            return view('sales::batches', [
                'period' => $period,
                'products' => $products->all(['id', 'name', 'code'], orderBy: 'name'),
                'batches' => $batches->inStock(),
            ]);
        }
        $canReceive = $request->user()->can('stock.receive');
        $canEditRates = $request->user()->can('products.rates');

        return view('sales::inventory', [
            'suppliers' => $canReceive ? SupplierAccount::orderBy('name')->pluck('name', 'id') : collect(),
            'period' => $period,
            'rows' => $inventory->stockFor($period),
            'batches' => $batches->inStock(),
            // Our stock beside what the distributors hold, for those who may see the distributors' files.
            'atDistributors' => $request->user()->can('imports.view')
                ? $distributorStock->totals($distributors->visible($request->user()->visibleDistributorIds(), ['id', 'name']), $period) : null,
            'products' => $products->active(['id', 'name', 'code']),
            'canReceive' => $canReceive,
            'canRevert' => $request->user()->can('stock.revert'),
            'canEditRates' => $canEditRates,
            // Name and code (rates permission) and starting stock (stock permission) editable in the rows.
            'editRows' => ($canReceive || $canEditRates) && $request->boolean('edit'),
            // keyBy keeps the last of each product: newest first, so that is its first opening entry (the one Save changes).
            'previousClosed' => MonthLock::isClosed(Period::fromRequest($request)->subMonth()),
            'periodClosed' => MonthLock::isClosed(Period::fromRequest($request)),
            // The Owner may change a closed month's stock without reopening it, giving a reason.
            'ownerEditsClosed' => $request->user()->isOwner(),
            'starting' => StockMovement::where('type', StockMovementType::Opening)->orderByDesc('id')->get(['product_id', 'units', 'moved_on'])->keyBy('product_id'),
        ]);
    }

    public function combined(SalesOverviewRequest $request, InventoryRepository $inventory, DistributorRepository $accounts, DistributorStockRepository $stock): View
    {
        $period = $request->period();
        $distributors = $accounts->visible($request->user()->visibleDistributorIds(), ['id', 'name']);
        $distributor = $request->filled('distributor') ? $distributors->find($request->integer('distributor')) ?? abort(404) : null;
        $products = $inventory->stockFor($period);
        $rows = $request->filled('product') ? $products->where('id', $request->integer('product')) : $products;
        abort_if($request->filled('product') && $rows->isEmpty(), 404);

        $atDistributors = $stock->totals($distributor ? collect([$distributor]) : $distributors, $period);

        return view('sales::combined', compact('period', 'distributors', 'distributor', 'products', 'rows', 'atDistributors'));
    }

    /** Saves one product's row: name, code, starting stock (each only with its permission). */
    public function correct(CorrectProductRequest $request, Product $product, CorrectProduct $correct): RedirectResponse
    {
        $correct->handle($product, $request->validated(), Period::fromRequest($request), $request->user());

        return back()->with('status', "{$product->fresh()->name} saved. Every month’s balance is worked out from the starting stock again.");
    }

    /** Inventory → Stock received tab. */
    public function receipts(Request $request, StockReceiptRepository $receipts): View
    {
        return view('sales::receipts', [
            'period' => Period::fromRequest($request),
            'suppliers' => $request->user()->can('stock.receive') ? SupplierAccount::orderBy('name')->pluck('name', 'id') : collect(),
            'receipts' => $receipts->latest(),
            'canRevert' => $request->user()->can('stock.revert'),
        ]);
    }

    /** One product's stock card for the month; opens in the inventory page's drawer. */
    public function card(Request $request, Product $product, InventoryRepository $inventory, StockBatches $batches): View
    {
        $period = Period::fromRequest($request);

        return view('sales::stock-card', [
            'period' => $period,
            'product' => $product,
            'card' => $inventory->movements($product->id, $period),
            'stock' => $batches->forProduct($product->id),
            'canReceive' => $request->user()->can('stock.receive'),
            'canEditRates' => $request->user()->can('products.rates'),
        ]);
    }
}
