<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class ModerationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::define('manage-moderation', fn (User $user): bool => $user->isAdmin());

        RateLimiter::for('moderation-flags', function (Request $request): array {
            $perHour = max(1, (int) config('moderation.flag_rate_limit_per_hour', 5));
            $ipPerHour = max($perHour, (int) config('moderation.flag_ip_rate_limit_per_hour', 25));

            return [
                Limit::perHour($perHour)->by(
                    $request->user() ? 'mod-user:'.$request->user()->id : 'mod-guest:'.$request->ip()
                ),
                Limit::perHour($ipPerHour)->by('mod-ip:'.$request->ip()),
            ];
        });
    }
}
