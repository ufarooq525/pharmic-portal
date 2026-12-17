<?php

use App\Modules\Ledger\Http\Controllers\Web\DirectStatementController;
use App\Modules\Ledger\Http\Controllers\Web\LedgerPageController;
use App\Modules\Ledger\Http\Controllers\Web\OpeningsController;
use App\Modules\Ledger\Http\Controllers\Web\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth','permission:ledger.view','all-distributors'])->prefix('ledger/suppliers')->name('suppliers.')->controller(SupplierController::class)->group(function () {
    Route::get('{supplier?}', 'index')->whereNumber('supplier')->name('index');
    Route::post('/', 'store')->middleware('permission:stock.receive')->name('store');
    Route::post('{supplier}/payments', 'pay')->middleware('permission:ledger.record')->name('pay');
});
Route::post('inventory/receipts/{receipt}/supplier', [SupplierController::class,'link'])
    ->middleware(['auth','permission:stock.receive'])->name('suppliers.link');

// An account is a distributor ("d:5") or a direct customer ("c:42"), passed as ?account= / account=.
Route::middleware('auth')->prefix('ledger')->name('ledger.')->controller(LedgerPageController::class)->group(function () {
    Route::get('/', 'index')->middleware('permission:ledger.view')->name('index');
    Route::get('direct', DirectStatementController::class)->middleware('permission:ledger.view')->name('direct');
    Route::get('balances/export', 'exportBalances')->middleware('permission:ledger.view')->name('balances.export');
    Route::get('statement/export', 'export')->middleware('permission:ledger.view')->name('export');
    Route::put('accounts/{key}', 'updateProfile')->where('key', '[dc]:[0-9]+')->middleware('permission:ledger.view')->name('profile');
    Route::post('payments', 'store')->middleware('permission:ledger.record')->name('payments.store');
    Route::post('payments/{payment}/match', 'matchReceipt')->whereNumber('payment')->middleware(['permission:ledger.view', 'permission:ledger.record'])->name('payments.match');
    Route::delete('payments/{payment}', 'destroy')->middleware('permission:ledger.remove')->name('payments.destroy');
});

// Go-live figures: opening balances per account and starting stock per product, each from a CSV.
Route::middleware(['auth', 'permission:months.openings'])->prefix('openings')->name('openings.')->controller(OpeningsController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('balances/template', 'balancesTemplate')->name('balances.template');
    Route::get('stock/template', 'stockTemplate')->name('stock.template');
    Route::post('balances', 'balances')->name('balances');
    Route::post('stock', 'stock')->name('stock');
    // Super admin only (checked by the request): wipes what was entered while testing.
    Route::post('clear', 'clear')->name('clear');
});
