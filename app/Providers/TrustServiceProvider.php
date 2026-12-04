<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Trust\TrustScoreCalculator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Everything the Community Trust Score module needs to boot.
 * Kept separate from AppServiceProvider so it merges cleanly
 * into the group repository.
 */
class TrustServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One calculator per request, built from config/trust.php.
        $this->app->singleton(TrustScoreCalculator::class, fn () => new TrustScoreCalculator(config('trust')));
    }

    public function boot(): void
    {
        // Admin-only actions that are not tied to one institution
        // (fixture management, admin pages).
        Gate::define('manage-trust', fn (User $user) => $user->isAdmin());
    }
}
