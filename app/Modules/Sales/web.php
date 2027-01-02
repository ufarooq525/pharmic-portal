<?php

use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Http\Controllers\Web\DashboardPageController;
use App\Modules\Sales\Http\Controllers\Web\DistributorStockController;
use App\Modules\Sales\Http\Controllers\Web\InventoryController;
use App\Modules\Sales\Http\Controllers\Web\MonthLockController;
use App\Modules\Sales\Http\Controllers\Web\ReportController;
use App\Modules\Sales\Http\Controllers\Web\RepPerformanceController;
use App\Modules\Sales\Http\Controllers\Web\SalesOverviewController;
use App\Modules\Sales\Http\Controllers\Web\StockReceiptController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Everyone lands here after signing in; medical reps and people without the dashboard are sent on to their own home page.
Route::get('dashboard', DashboardPageController::class)->middleware(['auth', 'home'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('inventory', [InventoryController::class, 'index'])->middleware('permission:stock.view')->name('inventory.index');
    Route::get('inventory/combined', [InventoryController::class, 'combined'])
        ->middleware(['permission:stock.view', 'permission:imports.view'])->name('inventory.combined');
    Route::get('inventory/receipts', [InventoryController::class, 'receipts'])->middleware('permission:stock.view')->name('inventory.receipts.index');
    Route::get('inventory/{product}/card', [InventoryController::class, 'card'])->middleware('permission:stock.view')->name('inventory.card');
    // A product's row saved from the table; the request checks the permission each field needs.
    Route::put('inventory/products/{product}', [InventoryController::class, 'correct'])->middleware('permission:products.rates|stock.receive')->name('inventory.products.update');
    Route::middleware('permission:dashboard.view')->group(function () {
        Route::get('work-board', DashboardPageController::class)->name('workspace.board');
        Route::get('sales-overview', [SalesOverviewController::class, 'index'])->name('workspace.sales');
        Route::get('month-end', DashboardPageController::class)->name('workspace.close');
        Route::get('sales', [SalesOverviewController::class, 'index'])->name('sales.index');
        Route::get('sales/analysis', [SalesOverviewController::class, 'index'])->name('sales.analysis');
        Route::middleware('permission:imports.view')->group(function () {
            Route::get('sales/distributor-stock', [DistributorStockController::class, 'index'])->name('sales.stock');
            Route::post('sales/distributor-stock/{distributor}', [DistributorStockController::class, 'store'])->middleware('permission:imports.upload')->name('sales.stock.save');
        });
        Route::get('sales/export', [SalesOverviewController::class, 'export'])->name('sales.export');
        // Customer-wise sales now live on Distributor customers (one home for that list); old addresses go there.
        Route::get('customer-wise', fn (Request $r) => redirect()->to('/customers'.($r->getQueryString() ? '?'.$r->getQueryString() : ''), 301))->name('customer-wise.index');
        Route::get('reports/performance', [RepPerformanceController::class, 'show'])->name('reports.performance');
        Route::get('reports/performance/export', [RepPerformanceController::class, 'export'])->name('reports.performance.export');
        Route::get('reports/{type?}', [ReportController::class, 'show'])->whereIn('type', ReportType::values())->name('reports.show');
        Route::get('reports/{type}/export', [ReportController::class, 'export'])->whereIn('type', ReportType::values())->name('reports.export');
    });
});

Route::middleware('auth')->prefix('inventory/receipts')->name('inventory.receipts.')->controller(StockReceiptController::class)->group(function () {
    Route::get('template', 'template')->middleware('permission:stock.view')->name('template');
    Route::post('/', 'store')->middleware('permission:stock.receive')->name('store');
    Route::post('{receipt}/revert', 'revert')->middleware('permission:stock.revert')->name('revert');
});

// Month end: closing a month locks everything that would change its figures; reopening needs a reason.
Route::middleware(['auth', 'permission:months.close'])->prefix('months/{month}')->where(['month' => '\d{4}-\d{2}'])->name('months.')->controller(MonthLockController::class)->group(function () {
    Route::post('close', 'close')->name('close');
    Route::post('reopen', 'reopen')->name('reopen');
});
