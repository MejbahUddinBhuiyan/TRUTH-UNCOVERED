<?php

use App\Http\Controllers\Api\V1\AnalyticsSummaryController;
use App\Http\Controllers\Api\V1\BribeCalculatorController;
use App\Http\Controllers\Api\V1\IncidentAnalyticsController;
use App\Http\Controllers\Api\V1\OfflineDraftController;
use App\Http\Controllers\Api\V1\PublicCaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health', function () {
    try {
        DB::connection()->select('SELECT 1');

        return response()->json([
            'service' => 'Truth Uncovered',
            'status' => 'ok',
            'database' => 'connected',
        ]);
    } catch (Throwable $exception) {
        report($exception);

        return response()->json([
            'service' => 'Truth Uncovered',
            'status' => 'error',
            'database' => 'unavailable',
        ], 503);
    }
});

Route::prefix('v1')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::get(
            '/offline-drafts',
            [OfflineDraftController::class, 'index']
        );

        Route::post(
            '/offline-drafts/sync',
            [OfflineDraftController::class, 'sync']
        );

        Route::get(
            '/offline-drafts/{clientUuid}',
            [OfflineDraftController::class, 'show']
        )->whereUuid('clientUuid');

        Route::patch(
            '/offline-drafts/{clientUuid}',
            [OfflineDraftController::class, 'update']
        )->whereUuid('clientUuid');

        Route::delete(
            '/offline-drafts/{clientUuid}',
            [OfflineDraftController::class, 'destroy']
        )->whereUuid('clientUuid');
    });

Route::prefix('v1/public')->group(function () {
    Route::post('/analytics/summary', AnalyticsSummaryController::class)
        ->middleware('throttle:analytics-summary');

    Route::get('/analytics/bribe-average', BribeCalculatorController::class)
        ->middleware('throttle:60,1');

    Route::get('/analytics/incidents', IncidentAnalyticsController::class)
        ->middleware('throttle:60,1');

    Route::get(
        '/reports',
        [PublicCaseController::class, 'index']
    );

    Route::get(
        '/reports/{reference}',
        [PublicCaseController::class, 'show']
    )->where('reference', '[A-Za-z0-9-]+');

    Route::get(
        '/report-filters',
        [PublicCaseController::class, 'filters']
    );
});

// Community Trust Score module (Module 3, Member-3).
require __DIR__.'/trust_api.php';

// Citizen Report Making module (Module 1, Member-4).
require __DIR__.'/report_api.php';

// Encrypted Evidence Vault module (Member-2).
require __DIR__.'/evidence_api.php';

// Anonymous Reporting and Verified Citizen Badge (Member-3).
require __DIR__.'/verification_api.php';

// Interactive Public Incident Heatmap.
require __DIR__.'/heatmap_api.php';

// Civic Points, Achievement Badges, and Optional Public Leaderboard.
require __DIR__.'/civic_rewards_api.php';
