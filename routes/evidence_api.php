<?php

/*
|--------------------------------------------------------------------------
| Encrypted Evidence Vault API (Member-2, loaded from routes/api.php, prefix /api)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\EvidenceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'throttle:60,1'])
    ->group(function (): void {
        Route::get('/reports/{report}/evidence', [EvidenceController::class, 'index'])
            ->whereUuid('report');
        Route::post('/reports/{report}/evidence', [EvidenceController::class, 'store'])
            ->whereUuid('report')
            ->middleware('throttle:20,1');

        Route::get('/evidence/{evidence}', [EvidenceController::class, 'show'])
            ->whereUuid('evidence');
        Route::get('/evidence/{evidence}/preview', [EvidenceController::class, 'preview'])
            ->whereUuid('evidence');
        Route::get('/evidence/{evidence}/download', [EvidenceController::class, 'download'])
            ->whereUuid('evidence');
        Route::delete('/evidence/{evidence}', [EvidenceController::class, 'destroy'])
            ->whereUuid('evidence');
    });
