<?php

use App\Http\Controllers\Central\RegisterTenantController;
use Illuminate\Support\Facades\Route;

Route::post('register', RegisterTenantController::class)->middleware('throttle:10,60');

Route::middleware(['tenancy'])->group(function () {
    Route::prefix('auth')->group(base_path('routes/auth.php'));
    Route::group([], base_path('routes/settings.php'));
    Route::group([], base_path('routes/goods-in.php'));
    Route::group([], base_path('routes/traceability.php'));
    Route::group([], base_path('routes/goods-out.php'));
    Route::group([], base_path('routes/orders.php'));
    Route::group([], base_path('routes/shifts.php'));
    Route::group([], base_path('routes/evaluation.php'));
    Route::group([], base_path('routes/dashboard.php'));
    Route::group([], base_path('routes/warehouse.php'));
});
