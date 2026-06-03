<?php

use App\Http\Controllers\GoodsOut\CollectivePickupController;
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
    Route::get('/{goodsOut}/delivery-note', [GoodsOutController::class, 'downloadDeliveryNote']);
    Route::post('/{goodsOut}/products',                        [GoodsOutProductController::class, 'store']);
    Route::patch('/{goodsOut}/products/{goodsOutProduct}',     [GoodsOutProductController::class, 'update']);
    Route::delete('/{goodsOut}/products/{goodsOutProduct}',    [GoodsOutProductController::class, 'destroy']);
});

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('collective-pickups')->group(function () {
    Route::get('/',                                                                      [CollectivePickupController::class, 'index']);
    Route::get('/completed',                                                             [CollectivePickupController::class, 'indexCompleted']);
    Route::post('/',                                                                     [CollectivePickupController::class, 'store']);
    Route::get('/{collectivePickup}',                                                    [CollectivePickupController::class, 'show']);
    Route::delete('/{collectivePickup}',                                                 [CollectivePickupController::class, 'destroy']);
    Route::post('/{collectivePickup}/complete',                                          [CollectivePickupController::class, 'complete']);
    Route::get('/{collectivePickup}/available-goods-outs',                               [CollectivePickupController::class, 'availableGoodsOuts']);
    Route::post('/{collectivePickup}/items',                                             [CollectivePickupController::class, 'addItem']);
    Route::delete('/{collectivePickup}/items/{collectivePickupItem}',                    [CollectivePickupController::class, 'removeItem']);
});
