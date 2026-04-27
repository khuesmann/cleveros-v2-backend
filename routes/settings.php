<?php

use App\Http\Controllers\Settings\EmployeeController;
use App\Http\Controllers\Settings\EmployeePositionController;
use App\Http\Controllers\Settings\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin'])->prefix('settings')->group(function () {
    Route::apiResource('users', UserController::class);
    Route::apiResource('employee-positions', EmployeePositionController::class);
    Route::apiResource('employees', EmployeeController::class);
});
