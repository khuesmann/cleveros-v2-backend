<?php

use App\Http\Controllers\Traceability\OrderTraceMaterialsController;
use App\Http\Controllers\Traceability\ProductOrderSearchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('traceability')->group(function () {
    Route::get('/product-orders',           [ProductOrderSearchController::class, 'index']);
    Route::get('/orders/{order}/materials', [OrderTraceMaterialsController::class, 'show']);
});
