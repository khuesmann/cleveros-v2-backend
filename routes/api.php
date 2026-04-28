<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['tenancy'])->group(function () {
    Route::prefix('auth')->group(base_path('routes/auth.php'));
    Route::group([], base_path('routes/settings.php'));
    Route::group([], base_path('routes/goods-in.php'));
    Route::group([], base_path('routes/goods-out.php'));
    Route::group([], base_path('routes/orders.php'));
    Route::group([], base_path('routes/shifts.php'));
});
