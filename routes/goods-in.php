<?php

use App\Http\Controllers\GoodsIn\GoodsInArticleSearchController;
use App\Http\Controllers\GoodsIn\GoodsInController;
use App\Http\Controllers\GoodsIn\GoodsInArticleTraceController;
use App\Http\Controllers\GoodsIn\GoodsInBestellungController;
use App\Http\Controllers\GoodsIn\GoodsInHaccpController;
use App\Http\Controllers\GoodsIn\GoodsInTraceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('goods-in')->group(function () {
    Route::get('/',                    [GoodsInController::class, 'index']);
    Route::post('/',                   [GoodsInController::class, 'store']);
    Route::get('/article-search',        [GoodsInArticleSearchController::class, 'index']);
    Route::get('/{goodsIn}',           [GoodsInController::class, 'show']);
    Route::patch('/{goodsIn}',         [GoodsInController::class, 'update']);
    Route::delete('/{goodsIn}',        [GoodsInController::class, 'destroy']);
    Route::post('/{goodsIn}/assign-slots',        [GoodsInController::class, 'assignSlots']);
    Route::post('/{goodsIn}/advance',             [GoodsInController::class, 'advance']);
    Route::post('/{goodsIn}/articles',            [GoodsInController::class, 'addArticle']);
    Route::patch('/{goodsIn}/articles/{article}', [GoodsInController::class, 'updateArticle']);
    Route::delete('/{goodsIn}/articles/{article}',[GoodsInController::class, 'removeArticle']);
    Route::get('/{goodsIn}/trace',                [GoodsInTraceController::class, 'show']);
    Route::get('/{goodsIn}/articles/{goodsInArticle}/trace', [GoodsInArticleTraceController::class, 'show']);
    Route::get('/{goodsIn}/bestellung',           [GoodsInBestellungController::class, 'print']);
    Route::put('/{goodsIn}/haccp',                [GoodsInHaccpController::class, 'upsert']);
    Route::delete('/{goodsIn}/haccp',             [GoodsInHaccpController::class, 'destroy']);
    Route::get('/{goodsIn}/haccp/pdf',            [GoodsInHaccpController::class, 'pdf']);
});
