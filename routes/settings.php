<?php

use App\Http\Controllers\Settings\ArticleBaseTypeController;
use App\Http\Controllers\Settings\ArticleController;
use App\Http\Controllers\Settings\ArticleNameController;
use App\Http\Controllers\Settings\ArticlePackagingNameController;
use App\Http\Controllers\Settings\ArticleSubTypeController;
use App\Http\Controllers\Settings\ArticleTypeController;
use App\Http\Controllers\Settings\CustomerAddressController;
use App\Http\Controllers\Settings\CustomerController;
use App\Http\Controllers\Settings\EmployeeController;
use App\Http\Controllers\Settings\EmployeePositionController;
use App\Http\Controllers\Settings\ForwarderController;
use App\Http\Controllers\Settings\HtSenderNameController;
use App\Http\Controllers\Settings\PalletTypeController;
use App\Http\Controllers\Settings\SupplierController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\WarehouseController;
use App\Http\Controllers\Settings\WorkStepController;
use App\Http\Controllers\Settings\WorkStepTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin'])->prefix('settings')->group(function () {
    Route::apiResource('users', UserController::class);
    Route::apiResource('employee-positions', EmployeePositionController::class);
    Route::apiResource('employees', EmployeeController::class);
    Route::apiResource('article-base-types', ArticleBaseTypeController::class);
    Route::apiResource('article-types', ArticleTypeController::class);
    Route::apiResource('article-sub-types', ArticleSubTypeController::class);
    Route::apiResource('article-names', ArticleNameController::class);
    Route::apiResource('article-packaging-names', ArticlePackagingNameController::class);
    Route::apiResource('articles', ArticleController::class);
    Route::apiResource('work-step-types', WorkStepTypeController::class);
    Route::apiResource('work-steps', WorkStepController::class);
    Route::apiResource('forwarders', ForwarderController::class);
    Route::apiResource('pallet-types', PalletTypeController::class);
    Route::get('legal-forms', [SupplierController::class, 'legalForms']);
    Route::apiResource('suppliers', SupplierController::class);
    Route::get('warehouses', [WarehouseController::class, 'index']);
    Route::post('warehouses/update', [WarehouseController::class, 'update']);
    Route::apiResource('customers', CustomerController::class);
    Route::apiResource('customer-addresses', CustomerAddressController::class);
    Route::apiResource('ht-sender-names', HtSenderNameController::class);
});
