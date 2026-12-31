<?php

use App\Modules\Imports\Http\Controllers\Web\CreditRepsController;
use App\Modules\Imports\Http\Controllers\Web\ImportPageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('imports')->name('imports.')->controller(ImportPageController::class)->group(function () {
    Route::middleware('permission:imports.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('review', 'review')->name('review');
        Route::get('{import}', 'show')->whereNumber('import')->name('show');
        Route::get('{import}/sales-export', 'salesExport')->name('sales-export');
        Route::get('{import}/file', 'file')->name('file');
        Route::get('{import}/view', 'view')->name('view');
        Route::get('{import}/stock-report', 'stockReportFile')->name('stock-report.file');
        Route::get('{import}/customers/{index}', 'customer')->whereNumber('index')->name('customer');
        Route::get('{import}/customers/{index}/pdf/{band}', 'customerImage')->whereNumber(['index', 'band'])->name('customer.image');
    });

    // Uploading and fixing a file, confirming it (posts to stock) and undoing it are separate permissions.
    Route::middleware('permission:imports.upload')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::post('{import}/map', 'map')->name('map');
        Route::post('{import}/stock-report', 'stockReport')->name('stock-report');
        // Correcting what was read, before confirming.
        Route::put('{import}/customers/{index}', 'updateCustomer')->whereNumber('index')->name('customer.update');
        Route::post('{import}/customers/{index}/lines', 'addLine')->whereNumber('index')->name('line.store');
        Route::post('{import}/lines', 'addLineToCustomer')->name('line.store.any');
        Route::put('{import}/lines/{row}', 'updateLine')->name('line.update');
        Route::delete('{import}/lines/{row}', 'removeLine')->name('line.destroy');
        Route::delete('{import}', 'discard')->name('discard');
    });
    // A customer's medical rep, while the file is reviewed (a new customer gets it on confirming).
    Route::put('{import}/customers/{index}/rep', 'customerRep')->whereNumber('index')->middleware('permission:customers.assign')->name('customer.rep');
    Route::post('{import}/confirm', 'confirm')->middleware('permission:imports.confirm')->name('confirm');
    // Files confirmed before their customers had a rep: credit those lines to the reps assigned now.
    Route::post('credit-reps', CreditRepsController::class)->middleware('permission:imports.confirm')->name('credit-reps');
    Route::post('{import}/reverse', 'reverse')->middleware('permission:imports.revert')->name('reverse');
});
