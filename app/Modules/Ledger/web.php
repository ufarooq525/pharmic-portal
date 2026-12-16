<?php

use App\Modules\Ledger\Http\Controllers\Web\LedgerPageController;
use Illuminate\Support\Facades\Route;

// An account is a distributor ("d:5") or a direct customer ("c:42"), passed as ?account= / account=.
Route::middleware('auth')->prefix('ledger')->name('ledger.')->controller(LedgerPageController::class)->group(function () {
    Route::get('/', 'index')->middleware('permission:ledger.view')->name('index');
    Route::get('balances/export', 'exportBalances')->middleware('permission:ledger.view')->name('balances.export');
    Route::get('statement/export', 'export')->middleware('permission:ledger.view')->name('export');
    Route::put('accounts/{key}', 'updateProfile')->where('key', '[dc]:[0-9]+')->middleware('permission:ledger.view')->name('profile');
    Route::post('payments', 'store')->middleware('permission:ledger.record')->name('payments.store');
    Route::delete('payments/{payment}', 'destroy')->middleware('permission:ledger.remove')->name('payments.destroy');
});

// Go-live figures: opening balances per account and starting stock per product, each from a CSV.
Route::middleware(['auth', 'permission:months.openings'])->prefix('openings')->name('openings.')->controller(\App\Modules\Ledger\Http\Controllers\Web\OpeningsController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('balances/template', 'balancesTemplate')->name('balances.template');
    Route::get('stock/template', 'stockTemplate')->name('stock.template');
    Route::post('balances', 'balances')->name('balances');
    Route::post('stock', 'stock')->name('stock');
    // Super admin only (checked by the request): wipes what was entered while testing.
    Route::post('clear', 'clear')->name('clear');
});
