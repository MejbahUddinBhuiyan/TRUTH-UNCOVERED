<?php

/*
|--------------------------------------------------------------------------
| Citizen Report Making web pages
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Web\ReportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require __DIR__.'/offline_web.php';

/*
|--------------------------------------------------------------------------
| Offline reporting session context
|--------------------------------------------------------------------------
|
| Returns only the current citizen account identifier.
| Guests and administrators receive a null owner.
| This response must never be cached.
|
*/

Route::get('/reports/offline-context', function (Request $request) {
    $user = $request->user();

    return response()->json([
        'owner' => $user && ! $user->isAdmin()
            ? (string) $user->getKey()
            : null,
    ])->header('Cache-Control', 'private, no-store');
})->name('reports.offline-context');

/*
|--------------------------------------------------------------------------
| Existing citizen reporting routes
|--------------------------------------------------------------------------
*/

Route::prefix('reports')
    ->name('reports.')
    ->middleware('auth')
    ->group(function (): void {
        Route::get('/', [ReportController::class, 'index'])
            ->name('index');

        Route::get('/create', [ReportController::class, 'create'])
            ->name('create');

        Route::post('/', [ReportController::class, 'store'])
            ->name('store');

        Route::get('/{report}', [ReportController::class, 'show'])
            ->whereUuid('report')
            ->name('show');

        Route::get('/{report}/edit', [ReportController::class, 'edit'])
            ->whereUuid('report')
            ->name('edit');

        Route::get('/{report}/tracking', [ReportController::class, 'tracking'])
            ->whereUuid('report')->name('tracking');
        Route::get('/{report}/case', [ReportController::class, 'casePage'])
            ->whereUuid('report')->name('case');
        Route::post('/{report}/follow-ups', [ReportController::class, 'storeFollowUp'])
            ->whereUuid('report')->middleware('throttle:20,1')->name('follow-ups.store');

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
