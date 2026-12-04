<?php

/*
|--------------------------------------------------------------------------
| Citizen Report Making web pages (loaded from routes/web.php)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Web\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')
    ->name('reports.')
    ->middleware('auth')
    ->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/create', [ReportController::class, 'create'])->name('create');
        Route::post('/', [ReportController::class, 'store'])->name('store');
        Route::get('/{report}', [ReportController::class, 'show'])
            ->whereUuid('report')
            ->name('show');
        Route::get('/{report}/edit', [ReportController::class, 'edit'])
            ->whereUuid('report')
            ->name('edit');
        Route::patch('/{report}', [ReportController::class, 'update'])
            ->whereUuid('report')
            ->name('update');
        Route::post('/{report}/submit', [ReportController::class, 'submit'])
            ->whereUuid('report')
            ->name('submit');
        Route::get('/{report}/confirmation', [ReportController::class, 'confirmation'])
            ->whereUuid('report')
            ->name('confirmation');
        Route::delete('/{report}', [ReportController::class, 'destroy'])
            ->whereUuid('report')
            ->name('destroy');
    });
