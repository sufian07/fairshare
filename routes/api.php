<?php

use App\Http\Controllers\ApiController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->controller(ApiController::class)->prefix('requests')->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::get('/{repairRequest}', 'show')->whereNumber('repairRequest')->name('api.requests.show');
    Route::post('/{repairRequest}/cancel', 'cancel')->whereNumber('repairRequest');
});
