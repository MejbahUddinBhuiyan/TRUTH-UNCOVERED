<?php

/*
|--------------------------------------------------------------------------
| Community Trust Score web pages (loaded from routes/web.php)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Web\Trust\TrustAdminPageController;
use App\Http\Controllers\Web\Trust\TrustPageController;
use Illuminate\Support\Facades\Route;

// Public pages.
Route::prefix('trust')->name('trust.')->group(function () {
    Route::get('/', [TrustPageController::class, 'dashboard'])->name('dashboard');
    Route::get('/institutions', [TrustPageController::class, 'index'])->name('institutions.index');
    Route::get('/institutions/{institution}', [TrustPageController::class, 'show'])->name('institutions.show');
    Route::get('/methodology', [TrustPageController::class, 'methodology'])->name('methodology');
    Route::get('/compare', [TrustPageController::class, 'compare'])->name('compare');
});

// Administrators only.
Route::prefix('admin/trust')
    ->name('trust.admin.')
    ->middleware(['auth', 'can:manage-trust'])
    ->group(function () {
        Route::get('/', [TrustAdminPageController::class, 'index'])->name('index');
        Route::post('/institutions', [TrustAdminPageController::class, 'store'])->name('store');
        Route::post('/recalculate-all', [TrustAdminPageController::class, 'recalculateAll'])->name('recalculate-all');
        Route::get('/institutions/{institution}', [TrustAdminPageController::class, 'show'])->name('show');
        Route::patch('/institutions/{institution}', [TrustAdminPageController::class, 'update'])->name('update');
        Route::post('/institutions/{institution}/recalculate', [TrustAdminPageController::class, 'recalculate'])->name('recalculate');

        Route::post('/outcomes', [TrustAdminPageController::class, 'storeOutcome'])->name('outcomes.store');
        Route::get('/outcomes/{outcome}/edit', [TrustAdminPageController::class, 'editOutcome'])->name('outcomes.edit');
        Route::patch('/outcomes/{outcome}', [TrustAdminPageController::class, 'updateOutcome'])->name('outcomes.update');
        Route::delete('/outcomes/{outcome}', [TrustAdminPageController::class, 'destroyOutcome'])->name('outcomes.destroy');
    });
