<?php

/*
|--------------------------------------------------------------------------
| Public Incident Heatmap web page
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Web\HeatmapPageController;
use Illuminate\Support\Facades\Route;

Route::get('/incident-map', [HeatmapPageController::class, 'index'])
    ->name('heatmap.index');
