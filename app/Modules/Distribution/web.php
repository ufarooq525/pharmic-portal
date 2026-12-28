<?php

use App\Modules\Distribution\Http\Controllers\Web\CustomerPageController;
use App\Modules\Distribution\Http\Controllers\Web\DistributorPageController;
use App\Modules\Distribution\Http\Controllers\Web\MasterDataController;
use App\Modules\Distribution\Http\Controllers\Web\ProductRepController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('customers')->name('customers.')->group(function () {
    Route::get('/', [CustomerPageController::class, 'index'])->middleware('permission:customers.view')->name('index');
    Route::get('direct', [CustomerPageController::class, 'index'])->middleware('permission:customers.view')->name('direct.index');
    Route::get('distributor', [CustomerPageController::class, 'index'])->middleware('permission:customers.view')->name('distributor.index');
    Route::get('all', [CustomerPageController::class, 'index'])->middleware('permission:customers.view')->name('all.index');
    Route::get('export', [CustomerPageController::class, 'export'])->middleware('permission:customers.view')->name('export');
    Route::post('reps/undo', [CustomerPageController::class, 'undoAssignment'])->middleware('permission:customers.assign')->name('reps.undo');
    Route::put('reps', [CustomerPageController::class, 'assignRepsToMany'])->middleware('permission:customers.assign')->name('reps.bulk');
    Route::get('{customer}/products', [ProductRepController::class, 'edit'])->middleware('permission:customers.assign')->name('products.edit');
    Route::put('{customer}/products', [ProductRepController::class, 'update'])->middleware('permission:customers.assign')->name('products.update');
    Route::get('{customer}/salesmen', [ProductRepController::class, 'editSalesmen'])->middleware('permission:customers.assign')->name('salesmen.edit');
    Route::put('{customer}/salesmen', [ProductRepController::class, 'updateSalesmen'])->middleware('permission:customers.assign')->name('salesmen.update');
    Route::put('{customer}/reps', [CustomerPageController::class, 'assignReps'])->middleware('permission:customers.assign')->name('reps');
    Route::patch('{customer}/display-name', [CustomerPageController::class, 'renameImported'])->middleware(['permission:customers.view', 'permission:imports.upload'])->name('rename');
    // The company's own customers, invoiced directly.
    Route::post('direct', [CustomerPageController::class, 'storeDirect'])->middleware('permission:customers.add')->name('direct.store');
    Route::patch('{customer}/status', [CustomerPageController::class, 'status'])->middleware('permission:customers.delete')->name('status');
    Route::put('{customer}/direct', [CustomerPageController::class, 'updateDirect'])->middleware('permission:customers.add')->name('direct.update');
});

Route::middleware('auth')->prefix('distributors')->name('distributors.')->group(function () {
    Route::get('/', [DistributorPageController::class, 'index'])->middleware('permission:distributors.view')->name('index');
    Route::post('/', [DistributorPageController::class, 'store'])->middleware('permission:distributors.create')->name('store');
    Route::patch('{distributor}/status', [DistributorPageController::class, 'status'])->middleware('permission:distributors.delete')->name('status');
    Route::put('{distributor}', [DistributorPageController::class, 'update'])->middleware('permission:distributors.edit')->name('update');
    Route::delete('{distributor}/aliases/{alias}', [DistributorPageController::class, 'unlink'])->middleware('permission:distributors.unlink')->name('unlink');
});

// Medical reps have their own page; name matching is a tab of Distributors. (Both were under "Master data".)
Route::middleware('auth')->controller(MasterDataController::class)->group(function () {
    Route::get('medical-reps', 'reps')->middleware('permission:reps.view')->name('reps.index');
    Route::post('medical-reps', 'storeRep')->middleware('permission:reps.edit')->name('reps.store');
    Route::put('medical-reps/{rep}', 'updateRep')->middleware('permission:reps.edit')->name('reps.update');
    Route::patch('medical-reps/{rep}/status', 'repStatus')->middleware('permission:reps.edit')->name('reps.status');
    Route::get('distributors/name-matching', 'aliases')->middleware('permission:distributors.view')->name('aliases.index');
});

// Old addresses keep working.
Route::middleware('auth')->group(function () {
    $keepQuery = fn (Request $r, string $to) => redirect()->to($to.($r->getQueryString() ? '?'.$r->getQueryString() : ''), 301);
    Route::get('master-data/reps', fn (Request $r) => $keepQuery($r, '/medical-reps'));
    Route::get('master-data/name-matching', fn (Request $r) => $keepQuery($r, '/distributors/name-matching'));
    Route::get('master-data', fn () => redirect('/distributors', 301));
});
