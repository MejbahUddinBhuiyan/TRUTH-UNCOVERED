<?php

namespace App\View\Composers;

use App\Enums\ReportStatus;
use App\Models\EmailNotification;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportOrganizationAssignment;
use Illuminate\View\View;

/** Database-driven workflow cards that the existing dashboard does not already show. */
class AdminDashboardWorkflowComposer
{
    public function compose(View $view): void
    {
        $submitted = fn () => Report::query()->where('status', '!=', ReportStatus::Draft->value);

        $view->with('workflowStats', [
            ['awaiting_evidence', $submitted()->whereHas('evidenceRequests', fn ($q) => $q->where('status', ReportEvidenceRequest::PENDING))->count(), route('admin.reports.index', ['evidence_request' => 'pending'])],
            ['evidence_responded', $submitted()->whereHas('evidenceRequests', fn ($q) => $q->where('status', ReportEvidenceRequest::RESPONDED))->count(), route('admin.reports.index', ['evidence_request' => 'responded'])],
            ['assigned_cases', ReportOrganizationAssignment::query()->whereNotNull('active_lock')->count(), route('admin.reports.index', ['assignment' => 'active'])],
            ['verified_unassigned', $submitted()->where('status', ReportStatus::Verified->value)->whereDoesntHave('activeAssignment')->count(), route('admin.reports.index', ['status' => 'verified', 'assignment' => 'unassigned'])],
            ['email_failed', EmailNotification::query()->whereIn('status', [EmailNotification::FAILED, EmailNotification::DELIVERY_UNKNOWN])->count(), route('admin.email-notifications.index', ['status' => 'failed'])],
        ]);
    }
}
