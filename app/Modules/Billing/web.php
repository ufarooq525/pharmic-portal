<?php

use App\Modules\Billing\Http\Controllers\Web\DummyInvoiceController;
use App\Modules\Billing\Http\Controllers\Web\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:invoices.view'])->prefix('invoices/dummy')->name('invoices.dummy.')->controller(DummyInvoiceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('preview', 'preview')->middleware('permission:invoices.issue')->name('preview');
    Route::post('/', 'store')->middleware('permission:invoices.issue')->name('store');
    Route::get('{document}/print', 'print')->name('print');
});

Route::middleware('auth')->prefix('invoices')->name('invoices.')->controller(InvoiceController::class)->group(function () {
    Route::get('/', 'index')->middleware('permission:invoices.view')->name('index');
    Route::get('{invoice}/print', 'print')->middleware('permission:invoices.view')->name('print');
    Route::post('preview', 'preview')->middleware('permission:invoices.issue')->name('preview');
    Route::post('/', 'store')->middleware('permission:invoices.issue')->name('store');
    Route::post('transfer-out/preview', 'previewTransferOut')->middleware('permission:invoices.transfer_out')->name('transfer-out.preview');
    Route::post('transfer-out', 'storeTransferOut')->middleware('permission:invoices.transfer_out')->name('transfer-out');
    Route::post('{invoice}/cancel', 'cancel')->middleware('permission:invoices.cancel')->name('cancel');
});
