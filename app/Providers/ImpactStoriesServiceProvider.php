<?php

namespace App\Providers;

use App\View\Composers\AdminReportOutcomeComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** Bootstraps Impact Stories and Documented Outcomes. Kept separate so it merges cleanly. */
class ImpactStoriesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer('admin.reports.show', AdminReportOutcomeComposer::class);
    }
}
