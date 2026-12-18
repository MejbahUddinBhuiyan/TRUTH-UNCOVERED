<?php

/*
|--------------------------------------------------------------------------
| Impact Stories and Documented Outcomes
|--------------------------------------------------------------------------
| Loaded from routes/web.php.
*/

use App\Http\Controllers\Admin\CaseOutcomeController;
use App\Http\Controllers\Admin\ImpactStoryController as AdminImpactStoryController;
use App\Http\Controllers\Web\ImpactStoryController;
use Illuminate\Support\Facades\Route;

// Public pages: only published, still-eligible stories are ever returned.
Route::get('/impact-stories', [ImpactStoryController::class, 'index'])->name('impact-stories.index');
Route::get('/impact-stories/{slug}', [ImpactStoryController::class, 'show'])
    ->where('slug', '[a-z0-9\-]{3,190}')
    ->name('impact-stories.show');

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::post('/reports/{report}/outcome', [CaseOutcomeController::class, 'store'])
            ->whereUuid('report')->middleware('throttle:20,1')->name('reports.outcome.store');
        Route::post('/reports/{report}/outcome/verify', [CaseOutcomeController::class, 'verify'])
            ->whereUuid('report')->middleware('throttle:20,1')->name('reports.outcome.verify');

        Route::prefix('impact-stories')->name('impact-stories.')->group(function (): void {
            Route::get('/', [AdminImpactStoryController::class, 'index'])->name('index');
            Route::get('/create', [AdminImpactStoryController::class, 'create'])->name('create');
            Route::post('/', [AdminImpactStoryController::class, 'store'])->middleware('throttle:20,1')->name('store');
            Route::get('/{impactStory}', [AdminImpactStoryController::class, 'show'])->whereUuid('impactStory')->name('show');
            Route::get('/{impactStory}/edit', [AdminImpactStoryController::class, 'edit'])->whereUuid('impactStory')->name('edit');
            Route::put('/{impactStory}', [AdminImpactStoryController::class, 'update'])->whereUuid('impactStory')->middleware('throttle:20,1')->name('update');
            foreach (['submit', 'review', 'publish', 'withdraw', 'archive'] as $action) {
                Route::post('/{impactStory}/'.$action, [AdminImpactStoryController::class, $action])
                    ->whereUuid('impactStory')->middleware('throttle:20,1')->name($action);
            }
        });
    });
