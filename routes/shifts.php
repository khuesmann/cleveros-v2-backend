<?php

use App\Http\Controllers\Shifts\ShiftItemController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('shifts')->group(function () {
    Route::get('/',                     [ShiftItemController::class, 'index']);
    Route::post('/',                    [ShiftItemController::class, 'store']);
    Route::get('/{shiftItem}',          [ShiftItemController::class, 'show']);
    Route::patch('/{shiftItem}',        [ShiftItemController::class, 'update']);
    Route::delete('/{shiftItem}',       [ShiftItemController::class, 'destroy']);
    Route::post('/{shiftItem}/advance', [ShiftItemController::class, 'advance']);
});
