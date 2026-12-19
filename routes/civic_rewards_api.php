<?php

/*
|--------------------------------------------------------------------------
| Civic Points, Badges, and Optional Leaderboard REST API v1 routes
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Api\V1\CivicRewardsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:civic-rewards-api')->group(function (): void {
    Route::get('/public/leaderboard', [CivicRewardsController::class, 'publicLeaderboard'])
        ->name('api.v1.public.leaderboard');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/my-contributions', [CivicRewardsController::class, 'myContributions'])
            ->name('api.v1.my-contributions');
        Route::patch('/my-contributions/preferences', [CivicRewardsController::class, 'updatePreferences'])
            ->name('api.v1.my-contributions.preferences');
    });
});
