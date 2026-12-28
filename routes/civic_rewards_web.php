<?php

/*
|--------------------------------------------------------------------------
| Civic Points, Badges, and Optional Leaderboard web routes
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Admin\CivicContributionAdminController;
use App\Http\Controllers\Web\CivicContributionsController;
use App\Http\Controllers\Web\LeaderboardController;
use Illuminate\Support\Facades\Route;

Route::get('/leaderboard', [LeaderboardController::class, 'index'])
    ->name('leaderboard.index');

Route::middleware(['auth'])->group(function (): void {
    Route::get('/my-contributions', [CivicContributionsController::class, 'index'])
        ->name('civic.contributions');
    Route::post('/my-contributions/leaderboard-privacy', [CivicContributionsController::class, 'updateLeaderboardPrivacy'])
        ->middleware('throttle:30,1')
        ->name('civic.contributions.leaderboard-privacy');
    Route::post('/my-contributions/notifications/read', [CivicContributionsController::class, 'markNotificationsRead'])
        ->middleware('throttle:30,1')
        ->name('civic.contributions.notifications.read');
});

Route::middleware(['web', 'auth', 'admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/civic-contributions', [CivicContributionAdminController::class, 'index'])
        ->name('civic-contributions.index');
    Route::post('/reports/follow-ups/{followUp:uuid}/approve', [CivicContributionAdminController::class, 'approveFollowUp'])
        ->middleware('throttle:30,1')
        ->name('reports.follow-ups.approve');
    Route::post('/reports/follow-ups/{followUp:uuid}/invalidate', [CivicContributionAdminController::class, 'invalidateFollowUp'])
        ->middleware('throttle:30,1')
        ->name('reports.follow-ups.invalidate');
    Route::post('/civic-contributions/{approval:uuid}/invalidate', [CivicContributionAdminController::class, 'invalidateContribution'])
        ->middleware('throttle:30,1')
        ->name('civic-contributions.invalidate');
    Route::post('/civic-contributions/articles/{article}/approve', [CivicContributionAdminController::class, 'approveArticle'])
        ->whereNumber('article')
        ->middleware('throttle:30,1')
        ->name('civic-contributions.articles.approve');
    Route::post('/civic-contributions/adjust', [CivicContributionAdminController::class, 'adjustPoints'])
        ->middleware('throttle:30,1')
        ->name('civic-contributions.adjust');
});
