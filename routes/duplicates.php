<?php

/*
| Loaded by DuplicateDetectionServiceProvider.
| Prefix: /admin/duplicates   Name prefix: duplicates.
| Middleware already applied: web, auth, can:review-duplicates.
*/

use App\Http\Controllers\Admin\DuplicateReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DuplicateReportController::class, 'index'])->name('index');
Route::get('/status', [DuplicateReportController::class, 'status'])->name('status');
Route::post('/runs/{run}/retry', [DuplicateReportController::class, 'retry'])
    ->whereNumber('run')
    ->middleware('throttle:20,1')
    ->name('retry');
Route::get('/{match}', [DuplicateReportController::class, 'show'])
    ->whereNumber('match')
    ->name('show');
Route::post('/{match}/decision', [DuplicateReportController::class, 'decide'])
    ->whereNumber('match')
    ->middleware('throttle:20,1')
    ->name('decide');
