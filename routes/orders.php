<?php

use App\Http\Controllers\Orders\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('orders')->group(function () {
    Route::get('/',                 [OrderController::class, 'index']);
    Route::post('/',                [OrderController::class, 'store']);
    Route::get('/needs',            [OrderController::class, 'needs']);
    Route::get('/{order}',          [OrderController::class, 'show']);
    Route::patch('/{order}',        [OrderController::class, 'update']);
    Route::delete('/{order}',       [OrderController::class, 'destroy']);
    Route::post('/{order}/confirm', [OrderController::class, 'confirm']);
});
