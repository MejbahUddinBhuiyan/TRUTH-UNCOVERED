<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class CivicRewardsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Civic rewards services resolve through Laravel container injection.
    }

    public function boot(): void
    {
        Gate::define('manage-civic-rewards', fn (User $user): bool => $user->isAdmin());

        RateLimiter::for('civic-rewards-api', function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });
    }
}
