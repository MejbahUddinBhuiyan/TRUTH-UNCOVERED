<?php

namespace App\View\Composers;

use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportReviewDecision;
use App\Services\MultiAdmin\OrganizationAssignmentService;
use Illuminate\View\View;

/** Supplies the multi-admin workflow panels on the existing admin report page. */
class AdminReportWorkflowComposer
{
    public function __construct(private readonly OrganizationAssignmentService $assignments) {}

    public function compose(View $view): void
    {
        $report = $view->getData()['report'] ?? null;
        if (! $report instanceof Report) {
            return;
        }

        $evidenceRequests = $report->evidenceRequests()->with(['requester:id,name', 'closer:id,name'])->get();
        $assignments = $report->organizationAssignments()->with(['organization', 'assigner:id,name', 'events.actor:id,name'])->get();
        $active = $assignments->first(fn ($assignment) => $assignment->isActive());

        $view->with('workflow', [
            'evidenceRequests' => $evidenceRequests,
            'openEvidenceRequest' => $evidenceRequests->first(fn (ReportEvidenceRequest $request) => $request->isOpen()),
            'canRequestEvidence' => $report->status === ReportStatus::UnderReview
                && ! $evidenceRequests->contains(fn (ReportEvidenceRequest $request) => $request->isOpen()),
            'evidenceCount' => $report->evidenceItems()->count(),
            'assignments' => $assignments,
            'activeAssignment' => $active,
            'canAssign' => $this->assignments->canAssign($report),
            'assignmentRevision' => $this->assignments->revision($report),
            'organizations' => Organization::query()->active()->orderBy('name')->get(['uuid', 'name', 'name_bn', 'district']),
            'decisions' => $report->reviewDecisions()->with('admin:id,name')->get(),
            'rejectionCategories' => ReportReviewDecision::REJECTION_CATEGORIES,
            'auditEvents' => AdminAuditEvent::query()->where('report_id', $report->getKey())
                ->with('actor:id,name')->latest('created_at')->latest('id')->limit(40)->get(),
        ]);
    }
}
