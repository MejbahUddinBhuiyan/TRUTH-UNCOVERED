<?php

/*
|--------------------------------------------------------------------------
| Anonymous Reporting and Verified Citizen Badge (Member-3)
|--------------------------------------------------------------------------
| Loaded from routes/web.php.
*/

use App\Http\Controllers\Admin\CitizenVerificationReviewController;
use App\Http\Controllers\Web\CitizenVerification\CitizenVerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')
    ->prefix('citizen/verification')
    ->name('citizen.verification.')
    ->group(function (): void {
        Route::get('/', [CitizenVerificationController::class, 'index'])->name('index');
        Route::get('/create', [CitizenVerificationController::class, 'create'])->name('create');
        Route::post('/', [CitizenVerificationController::class, 'store'])
            ->middleware('throttle:5,10')
            ->name('store');
        Route::post('/{verification}/cancel', [CitizenVerificationController::class, 'cancel'])
            ->whereUuid('verification')
            ->middleware('throttle:10,1')
            ->name('cancel');
    });

Route::middleware(['auth', 'admin'])
    ->prefix('admin/citizen-verification')
    ->name('admin.citizen-verification.')
    ->group(function (): void {
        Route::get('/', [CitizenVerificationReviewController::class, 'index'])->name('index');
        Route::get('/{verification}', [CitizenVerificationReviewController::class, 'show'])
            ->whereUuid('verification')->name('show');
        Route::get('/{verification}/document', [CitizenVerificationReviewController::class, 'document'])
            ->whereUuid('verification')->middleware('throttle:30,1')->name('document');
        Route::post('/{verification}/start-review', [CitizenVerificationReviewController::class, 'startReview'])
            ->whereUuid('verification')->middleware('throttle:20,1')->name('start-review');
        Route::post('/{verification}/approve', [CitizenVerificationReviewController::class, 'approve'])
            ->whereUuid('verification')->middleware('throttle:20,1')->name('approve');
        Route::post('/{verification}/reject', [CitizenVerificationReviewController::class, 'reject'])
            ->whereUuid('verification')->middleware('throttle:20,1')->name('reject');
        Route::post('/{verification}/revoke', [CitizenVerificationReviewController::class, 'revoke'])
            ->whereUuid('verification')->middleware('throttle:10,1')->name('revoke');
    });
