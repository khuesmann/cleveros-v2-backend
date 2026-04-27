<?php

use App\Http\Controllers\Settings\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin'])->prefix('settings')->group(function () {
    Route::apiResource('users', UserController::class);
});
