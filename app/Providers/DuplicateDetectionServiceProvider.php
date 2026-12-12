<?php

namespace App\Providers;

use App\Http\Middleware\DuplicateReviewHeaders;
use App\Models\Report;
use App\Models\User;
use App\Observers\ReportDuplicateObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Everything the AI Duplicate Report Detector needs to boot.
 * Self-contained so it merges cleanly into the group repository:
 * it registers its own gate, observer and routes.
 */
class DuplicateDetectionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::define('review-duplicates', fn (User $user): bool => $user->isAdmin());

        Report::observe(ReportDuplicateObserver::class);

        Route::middleware(['web', 'auth', 'can:review-duplicates', DuplicateReviewHeaders::class])
            ->prefix('admin/duplicates')
            ->name('duplicates.')
            ->group(base_path('routes/duplicates.php'));
    }
}
