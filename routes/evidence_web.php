<?php

/*
|--------------------------------------------------------------------------
| Encrypted Evidence Vault web pages (Member-2, loaded from routes/web.php)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Web\Evidence\EvidencePageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/reports/{report}/evidence', [EvidencePageController::class, 'index'])
        ->whereUuid('report')
        ->name('evidence.index');

    Route::post('/reports/{report}/evidence', [EvidencePageController::class, 'store'])
        ->whereUuid('report')
        ->middleware('throttle:20,1')
        ->name('evidence.store');

    Route::prefix('evidence/{evidence}')
        ->whereUuid('evidence')
        ->name('evidence.')
        ->group(function (): void {
            Route::get('/', [EvidencePageController::class, 'show'])->name('show');
            Route::get('/preview', [EvidencePageController::class, 'preview'])
                ->middleware('throttle:120,1')
                ->name('preview');
            Route::get('/download', [EvidencePageController::class, 'download'])
                ->middleware('throttle:30,1')
                ->name('download');
            Route::delete('/', [EvidencePageController::class, 'destroy'])->name('destroy');
        });
});
