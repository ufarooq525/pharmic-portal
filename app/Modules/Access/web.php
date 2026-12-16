<?php

use App\Modules\Access\Http\Controllers\Web\AccountController;
use App\Modules\Access\Http\Controllers\Web\CompanySettingsController;
use App\Modules\Access\Http\Controllers\Web\ActivityController;
use App\Modules\Access\Http\Controllers\Web\LoginController;
use App\Modules\Access\Http\Controllers\Web\PortalSearchController;
use App\Modules\Access\Http\Controllers\Web\RoleController;
use App\Modules\Access\Http\Controllers\Web\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:10,1');
});

Route::get('find', PortalSearchController::class)->middleware('auth')->name('portal.find');

Route::post('logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'permission:users.manage'])->prefix('users')->name('users.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::put('{user}', [UserController::class, 'update'])->whereNumber('user')->name('update');
    Route::patch('{user}/status', [UserController::class, 'status'])->whereNumber('user')->name('status');

    Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
    Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
});

// Setup, Company settings (same permission as Users & roles). The logo itself is public: the sign-in page shows it.
Route::middleware(['auth', 'permission:users.manage'])->prefix('company')->name('company.')->controller(CompanySettingsController::class)->group(function () {
    Route::get('/', 'edit')->name('edit');
    Route::put('/', 'update')->name('update');
});
Route::get('company/logo', [CompanySettingsController::class, 'logo'])->name('company.logo');

Route::get('activity', ActivityController::class)->middleware(['auth', 'permission:activity.view', 'all-distributors'])->name('activity.index');

Route::middleware('auth')->prefix('account')->name('account.')->controller(AccountController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::put('password', 'updatePassword')->middleware('throttle:6,1')->name('password');
});
