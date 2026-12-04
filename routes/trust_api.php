<?php

/*
|--------------------------------------------------------------------------
| Community Trust Score API (loaded from routes/api.php, prefix /api)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\Admin\OutcomeFixtureController;
use App\Http\Controllers\Api\V1\Admin\TrustAdminController;
use App\Http\Controllers\Api\V1\InstitutionController;
use App\Http\Controllers\Api\V1\TrustController;
use App\Models\Institution;
use Illuminate\Support\Facades\Route;

// Public, read-only aggregate information.
Route::prefix('v1')
    ->middleware('throttle:60,1')
    ->group(function () {
        Route::get('/institutions', [InstitutionController::class, 'index']);
        Route::get('/institutions/{institution}', [InstitutionController::class, 'show']);
        Route::get('/institutions/{institution}/trust', [InstitutionController::class, 'trust']);

        Route::get('/trust/methodology', [TrustController::class, 'methodology']);
        Route::get('/trust/compare', [TrustController::class, 'compare']);
    });

// Administrators only (Sanctum token + policy).
Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'throttle:30,1'])
    ->group(function () {
        Route::post('/institutions', [TrustAdminController::class, 'store'])
            ->can('create', Institution::class);

        Route::patch('/institutions/{institution}', [TrustAdminController::class, 'update'])
            ->can('update', 'institution');

        Route::post('/institutions/{institution}/trust/recalculate', [TrustAdminController::class, 'recalculate'])
            ->can('recalculate', 'institution');

        Route::get('/institutions/{institution}/trust/audit-logs', [TrustAdminController::class, 'auditLogs'])
            ->can('viewAuditLogs', 'institution');

        Route::get('/institutions/{institution}/outcomes', [TrustAdminController::class, 'outcomes'])
            ->can('manage-trust');

        Route::post('/outcome-fixtures', [OutcomeFixtureController::class, 'store'])
            ->can('manage-trust');

        Route::patch('/outcome-fixtures/{outcome}', [OutcomeFixtureController::class, 'update'])
            ->can('manage-trust');

        Route::delete('/outcome-fixtures/{outcome}', [OutcomeFixtureController::class, 'destroy'])
            ->can('manage-trust');
    });
