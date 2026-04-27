<?php

use App\Http\Controllers\GoodsIn\GoodsInController;
use App\Http\Controllers\GoodsIn\GoodsInTraceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('goods-in')->group(function () {
    Route::get('/',                    [GoodsInController::class, 'index']);
    Route::post('/',                   [GoodsInController::class, 'store']);
    Route::get('/{goodsIn}',           [GoodsInController::class, 'show']);
    Route::patch('/{goodsIn}',         [GoodsInController::class, 'update']);
    Route::delete('/{goodsIn}',        [GoodsInController::class, 'destroy']);
    Route::post('/{goodsIn}/advance',  [GoodsInController::class, 'advance']);
    Route::get('/{goodsIn}/trace',     [GoodsInTraceController::class, 'show']);
});
