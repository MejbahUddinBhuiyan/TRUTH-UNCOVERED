<?php

/*
|--------------------------------------------------------------------------
| Verified Citizen badge API for citizens (Member-3, prefix /api)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\CitizenVerificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/citizen/verification')
    ->middleware(['auth:sanctum', 'throttle:30,1'])
    ->group(function (): void {
        Route::get('/', [CitizenVerificationController::class, 'show']);
        Route::post('/', [CitizenVerificationController::class, 'store'])->middleware('throttle:5,10');
        Route::post('/{verification}/cancel', [CitizenVerificationController::class, 'cancel'])->whereUuid('verification');
    });
