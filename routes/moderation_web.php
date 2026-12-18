<?php

/*
|--------------------------------------------------------------------------
| Fraud & Spam Moderation web routes (Module 2, Feature 4)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Admin\FlaggedReportController;
use App\Http\Controllers\Admin\ModerationDashboardController;
use App\Http\Controllers\Admin\OffenderManagementController;
use App\Http\Controllers\Web\ReportFlagController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Citizen report flagging (authenticated citizens only)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function (): void {
    Route::post('/reports/{reportIdentifier}/flags', [ReportFlagController::class, 'store'])
        ->middleware('throttle:moderation-flags')
        ->name('reports.flags.store');

    Route::get('/reports/{reportIdentifier}/flag-status', [ReportFlagController::class, 'status'])
        ->name('reports.flags.status');
});

/*
|--------------------------------------------------------------------------
| Administrator moderation workspace (inside unified Admin Panel)
|--------------------------------------------------------------------------
*/

Route::prefix('admin/moderation')
    ->name('admin.moderation.')
    ->middleware(['auth', 'admin', 'can:manage-moderation'])
    ->group(function (): void {
        Route::get('/', [ModerationDashboardController::class, 'index'])
            ->name('dashboard');

        Route::get('/queue', [FlaggedReportController::class, 'queue'])
            ->name('queue');

        Route::get('/cases/{moderationCase}', [FlaggedReportController::class, 'show'])
            ->whereUuid('moderationCase')
            ->name('cases.show');

        Route::post('/cases/{moderationCase}/start-review', [FlaggedReportController::class, 'startReview'])
            ->whereUuid('moderationCase')
            ->middleware('throttle:30,1')
            ->name('cases.start-review');

        Route::post('/cases/{moderationCase}/decide', [FlaggedReportController::class, 'decide'])
            ->whereUuid('moderationCase')
            ->middleware('throttle:30,1')
            ->name('cases.decide');

        Route::get('/offenders', [OffenderManagementController::class, 'index'])
            ->name('offenders.index');

        Route::get('/offenders/{user}', [OffenderManagementController::class, 'show'])
            ->whereNumber('user')
            ->name('offenders.show');

        Route::post('/offenders/{user}/actions', [OffenderManagementController::class, 'storeAction'])
            ->whereNumber('user')
            ->middleware('throttle:30,1')
            ->name('offenders.actions.store');

        Route::post('/actions/{action}/revoke', [OffenderManagementController::class, 'revokeAction'])
            ->whereNumber('action')
            ->middleware('throttle:30,1')
            ->name('actions.revoke');
    });
