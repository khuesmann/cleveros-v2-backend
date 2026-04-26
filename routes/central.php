<?php

use App\Http\Controllers\Central\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware('central')->prefix('central')->group(function () {
    Route::get('tenants', [TenantController::class, 'index']);
    Route::post('tenants', [TenantController::class, 'store']);
    Route::delete('tenants/{tenant}', [TenantController::class, 'destroy']);
});
