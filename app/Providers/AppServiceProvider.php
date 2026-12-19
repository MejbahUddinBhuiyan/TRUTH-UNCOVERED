<?php

namespace App\Providers;

use App\Models\PublicCaseSummary;
use App\Observers\PublicCaseSummaryObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        PublicCaseSummary::observe(PublicCaseSummaryObserver::class);

        RateLimiter::for('analytics-summary', fn (Request $request) => [
            Limit::perMinute(3)->by('ip:'.$request->ip()),
            Limit::perMinute(20)->by('global'),
        ]);
    }
}
