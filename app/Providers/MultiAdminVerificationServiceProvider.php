<?php

namespace App\Providers;

use App\Models\ReportStatusHistory;
use App\Observers\ReportStatusHistoryWorkflowObserver;
use App\View\Composers\AdminDashboardWorkflowComposer;
use App\View\Composers\AdminReportWorkflowComposer;
use App\View\Composers\CitizenCaseWorkflowComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Bootstraps Multi-Admin Report Verification, Organization Assignment and
 * Brevo Email Notifications. Kept separate so it merges cleanly.
 */
class MultiAdminVerificationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        ReportStatusHistory::observe(ReportStatusHistoryWorkflowObserver::class);

        // Panels added to existing pages without changing their controllers.
        View::composer('admin.reports.show', AdminReportWorkflowComposer::class);
        View::composer('reports.case', CitizenCaseWorkflowComposer::class);
        View::composer('admin.dashboard', AdminDashboardWorkflowComposer::class);
    }
}
