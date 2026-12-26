<?php

/*
|--------------------------------------------------------------------------
| Public Incident Heatmap REST API v1 endpoints
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\IncidentHeatmapController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/public/heatmap')->name('api.v1.public.heatmap.')->group(function (): void {
    Route::get('/incidents', IncidentHeatmapController::class)
        ->middleware('throttle:60,1')
        ->name('incidents');
});
