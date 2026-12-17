<?php

use App\Modules\Offline\Http\Controllers\Web\DeviceController;
use App\Modules\Offline\Http\Controllers\Web\DraftController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'cache.headers:no_store;private'])->prefix('offline-access')->name('offline.')->group(function () {
    Route::get('session', [DeviceController::class, 'session'])->name('session');
    Route::post('enrol', [DeviceController::class, 'enrol'])->middleware('throttle:15,1')->name('enrol');
    Route::get('catalog', [DeviceController::class, 'catalog'])->name('catalog');
    Route::get('devices', [DeviceController::class, 'index'])->name('devices');
    Route::post('devices/{device}', [DeviceController::class, 'decide'])->whereNumber('device')->name('decide');
    Route::prefix('drafts/{draft}')->whereUuid('draft')->group(function () {
        Route::get('status', [DraftController::class, 'status'])->name('status');
        Route::post('invoice/{step}', [DraftController::class, 'invoice'])->whereIn('step', ['review', 'post'])->middleware('permission:invoices.view')->name('invoice');
        Route::post('payment/{step}', [DraftController::class, 'payment'])->whereIn('step', ['review', 'post'])->middleware('permission:ledger.view')->name('payment');
    });
});
