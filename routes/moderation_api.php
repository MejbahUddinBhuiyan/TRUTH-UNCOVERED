<?php

/*
|--------------------------------------------------------------------------
| Fraud & Spam Moderation REST API v1 routes (Module 2, Feature 4)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\Admin\ModerationAdminController;
use App\Http\Controllers\Api\V1\ReportFlagController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware('auth:sanctum')
    ->group(function (): void {
        Route::post('/reports/{reportIdentifier}/flags', [ReportFlagController::class, 'store'])
            ->middleware('throttle:moderation-flags')
            ->name('reports.flags.store');

        Route::get('/reports/{reportIdentifier}/flag-status', [ReportFlagController::class, 'status'])
            ->name('reports.flags.status');

        Route::prefix('admin/moderation')
            ->name('admin.moderation.')
            ->middleware(['admin', 'can:manage-moderation'])
            ->group(function (): void {
                Route::get('/queue', [ModerationAdminController::class, 'queue'])
                    ->name('queue');

                Route::get('/cases/{moderationCase}', [ModerationAdminController::class, 'show'])
                    ->whereUuid('moderationCase')
                    ->name('cases.show');

                Route::post('/cases/{moderationCase}/start-review', [ModerationAdminController::class, 'startReview'])
                    ->whereUuid('moderationCase')
                    ->middleware('throttle:30,1')
                    ->name('cases.start-review');

                Route::post('/cases/{moderationCase}/decide', [ModerationAdminController::class, 'decide'])
                    ->whereUuid('moderationCase')
                    ->middleware('throttle:30,1')
                    ->name('cases.decide');

                Route::get('/offenders', [ModerationAdminController::class, 'offenders'])
                    ->name('offenders.index');

                Route::post('/offenders/{user}/actions', [ModerationAdminController::class, 'storeUserAction'])
                    ->whereNumber('user')
                    ->middleware('throttle:30,1')
                    ->name('offenders.actions.store');

                Route::post('/actions/{action}/revoke', [ModerationAdminController::class, 'revokeUserAction'])
                    ->whereNumber('action')
                    ->middleware('throttle:30,1')
                    ->name('actions.revoke');
            });
    });
