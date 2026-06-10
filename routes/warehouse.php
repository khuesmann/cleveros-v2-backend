<?php

use App\Http\Controllers\Warehouse\WarehouseExpiryController;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('warehouse')->group(function () {
    Route::get('expiry', WarehouseExpiryController::class);
});
