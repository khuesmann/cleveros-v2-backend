<?php

use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::get('login', [AdminLoginController::class, 'showLogin'])->name('admin.login');
    Route::post('login', [AdminLoginController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware('auth:admin')->group(function () {
        Route::post('logout', [AdminLoginController::class, 'logout'])->name('admin.logout');
        Route::get('/', [AdminDashboardController::class, 'index'])->name('admin.dashboard');

        Route::prefix('api')->group(function () {
            Route::get('stats', [AdminApiController::class, 'stats']);
            Route::get('tenants', [AdminApiController::class, 'tenants']);
            Route::post('tenants', [AdminApiController::class, 'store']);
            Route::delete('tenants/{id}', [AdminApiController::class, 'destroy']);
            Route::post('tenants/{id}/token', [AdminApiController::class, 'token']);
            Route::get('tenants/{id}/stats', [AdminApiController::class, 'tenantStats']);
        });
    });
});
