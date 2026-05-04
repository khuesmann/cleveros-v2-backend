<?php

use App\Http\Controllers\Shifts\ShiftItemController;
use App\Http\Controllers\Shifts\ShiftItemMixtureController;
use App\Http\Controllers\Shifts\ShiftItemFruitController;
use App\Http\Controllers\Shifts\ShiftItemBrineController;
use App\Http\Controllers\Shifts\ShiftItemPackagingController;
use App\Http\Controllers\Shifts\ShiftEmployeeController;
use App\Http\Controllers\Shifts\ShiftItemSemiFinishedProductMixtureController;
use App\Http\Controllers\Shifts\ShiftItemStoredProductController;
use App\Http\Controllers\Shifts\ShiftTypeController;
use App\Http\Controllers\Shifts\ShiftItemWeightControlController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('shifts')->group(function () {
    Route::get('/types',                [ShiftTypeController::class, 'index']);

    // Shallow GET used by the warehouse-assignment page — not nested under /{shiftItem}
    Route::get('/stored-products/{storedProduct}', [ShiftItemStoredProductController::class, 'show']);

    Route::get('/',                     [ShiftItemController::class, 'index']);
    Route::post('/',                    [ShiftItemController::class, 'store']);
    Route::get('/{shiftItem}',          [ShiftItemController::class, 'show']);
    Route::patch('/{shiftItem}',        [ShiftItemController::class, 'update']);
    Route::delete('/{shiftItem}',       [ShiftItemController::class, 'destroy']);
    Route::post('/{shiftItem}/advance', [ShiftItemController::class, 'advance']);

    // Mixtures
    Route::post('/{shiftItem}/mixtures',                                [ShiftItemMixtureController::class, 'store']);
    Route::patch('/{shiftItem}/mixtures/{shiftItemMixture}',            [ShiftItemMixtureController::class, 'update']);
    Route::delete('/{shiftItem}/mixtures/{shiftItemMixture}',           [ShiftItemMixtureController::class, 'destroy']);

    // Fruits
    Route::post('/{shiftItem}/fruits',                                  [ShiftItemFruitController::class, 'store']);
    Route::patch('/{shiftItem}/fruits/{shiftItemFruit}',                [ShiftItemFruitController::class, 'update']);
    Route::delete('/{shiftItem}/fruits/{shiftItemFruit}',               [ShiftItemFruitController::class, 'destroy']);

    // Brines
    Route::post('/{shiftItem}/brines',                                  [ShiftItemBrineController::class, 'store']);
    Route::patch('/{shiftItem}/brines/{shiftItemBrine}',                [ShiftItemBrineController::class, 'update']);
    Route::delete('/{shiftItem}/brines/{shiftItemBrine}',               [ShiftItemBrineController::class, 'destroy']);

    // Packagings
    Route::post('/{shiftItem}/packagings',                              [ShiftItemPackagingController::class, 'store']);
    Route::patch('/{shiftItem}/packagings/{shiftItemPackaging}',        [ShiftItemPackagingController::class, 'update']);
    Route::delete('/{shiftItem}/packagings/{shiftItemPackaging}',       [ShiftItemPackagingController::class, 'destroy']);

    // Employees
    Route::post('/{shiftItem}/employees',                               [ShiftEmployeeController::class, 'store']);
    Route::patch('/{shiftItem}/employees/{shiftEmployee}',              [ShiftEmployeeController::class, 'update']);
    Route::delete('/{shiftItem}/employees/{shiftEmployee}',             [ShiftEmployeeController::class, 'destroy']);

    // Semi-Finished Mixtures
    Route::post('/{shiftItem}/semi-finished-mixtures',                  [ShiftItemSemiFinishedProductMixtureController::class, 'store']);
    Route::patch('/{shiftItem}/semi-finished-mixtures/{sfMixture}',     [ShiftItemSemiFinishedProductMixtureController::class, 'update']);
    Route::delete('/{shiftItem}/semi-finished-mixtures/{sfMixture}',    [ShiftItemSemiFinishedProductMixtureController::class, 'destroy']);

    // Stored Products
    Route::post('/{shiftItem}/stored-products',                              [ShiftItemStoredProductController::class, 'store']);
    Route::patch('/{shiftItem}/stored-products/{storedProduct}',             [ShiftItemStoredProductController::class, 'update']);
    Route::delete('/{shiftItem}/stored-products/{storedProduct}',            [ShiftItemStoredProductController::class, 'destroy']);
    Route::post('/{shiftItem}/stored-products/{storedProduct}/assign-slots', [ShiftItemStoredProductController::class, 'assignSlots']);

    // Weight Controls
    Route::post('/{shiftItem}/weight-controls',                          [ShiftItemWeightControlController::class, 'store']);
    Route::patch('/{shiftItem}/weight-controls/{weightControl}',         [ShiftItemWeightControlController::class, 'update']);
    Route::delete('/{shiftItem}/weight-controls/{weightControl}',        [ShiftItemWeightControlController::class, 'destroy']);
});
