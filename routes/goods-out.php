<?php

use App\Http\Controllers\GoodsOut\GoodsOutController;
use App\Http\Controllers\GoodsOut\GoodsOutProductController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('goods-out')->group(function () {
    Route::get('/',                    [GoodsOutController::class, 'index']);
    Route::post('/',                   [GoodsOutController::class, 'store']);
    Route::get('/{goodsOut}',          [GoodsOutController::class, 'show']);
    Route::patch('/{goodsOut}',        [GoodsOutController::class, 'update']);
    Route::delete('/{goodsOut}',       [GoodsOutController::class, 'destroy']);
    Route::post('/{goodsOut}/advance', [GoodsOutController::class, 'advance']);
    Route::post('/{goodsOut}/products',                        [GoodsOutProductController::class, 'store']);
    Route::patch('/{goodsOut}/products/{goodsOutProduct}',     [GoodsOutProductController::class, 'update']);
    Route::delete('/{goodsOut}/products/{goodsOutProduct}',    [GoodsOutProductController::class, 'destroy']);
});
