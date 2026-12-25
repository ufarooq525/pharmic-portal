<?php

use App\Modules\Payroll\Http\Controllers\Web\MyTerritoryController;
use App\Modules\Payroll\Http\Controllers\Web\PayrollController;
use App\Modules\Payroll\Http\Controllers\Web\SalesmanPayController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('payroll')->name('payroll.')->controller(PayrollController::class)->group(function () {
    Route::get('/', 'index')->middleware(['permission:payroll.view', 'all-distributors'])->name('index');
    Route::middleware(['permission:payroll.view', 'all-distributors', 'permission:invoices.view', 'permission:imports.view'])->group(function () {
        Route::get('pack-preview', 'packs')->name('packs');
        Route::get('pack-preview/export', 'exportPacks')->name('packs.export');
        Route::post('pack-preview/start', 'packStart')->middleware('permission:payroll.adjust')->name('packs.start');
    });
    Route::middleware(['permission:payroll.view', 'all-distributors', 'permission:invoices.view', 'permission:imports.view'])
        ->controller(SalesmanPayController::class)->prefix('salesmen')->name('salesmen')->group(function () {
            Route::get('/', 'index');
            Route::post('{salesman}/payments', 'record')->middleware('permission:payroll.adjust')->name('.record');
            Route::get('{salesman}/slip', 'slip')->name('.slip');
        });
    Route::post('{rep}/payments', 'record')->middleware(['permission:payroll.view', 'permission:payroll.adjust', 'all-distributors'])->name('record');
    Route::put('{rep}', 'adjust')->middleware(['permission:payroll.adjust', 'all-distributors'])->name('adjust');
    Route::get('{rep}/payslip', 'payslip')->name('payslip'); // checked in the controller: payroll.view, or the rep themself
});

Route::get('payroll/distributor-sales', \App\Modules\Payroll\Http\Controllers\Web\DistributorIncentivesController::class)
    ->middleware(['auth','permission:payroll.view','all-distributors','permission:invoices.view','permission:imports.view'])
    ->name('payroll.distributor');
Route::get('my-territory', MyTerritoryController::class)->middleware('auth')->name('my.index');
