<?php

/*
|--------------------------------------------------------------------------
| Report Making API routes (loaded from routes/api.php, prefix /api)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'throttle:60,1'])
    ->group(function (): void {
        Route::get('/reports/my', [ReportController::class, 'my']);
        Route::post('/reports', [ReportController::class, 'store']);
        Route::get('/reports/{report}', [ReportController::class, 'show'])
            ->whereUuid('report');
        Route::patch('/reports/{report}', [ReportController::class, 'update'])
            ->whereUuid('report');
        Route::delete('/reports/{report}', [ReportController::class, 'destroy'])
            ->whereUuid('report');
        Route::post('/reports/{report}/submit', [ReportController::class, 'submit'])
            ->whereUuid('report');
    });
