<?php

use App\Http\Controllers\EvaluationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('evaluation')->group(function () {
    Route::get('shifts',   [EvaluationController::class, 'shifts']);
    Route::get('products', [EvaluationController::class, 'products']);
});
