<?php

namespace App\View\Composers;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportEvidenceRequest;
use App\Models\ReportOrganizationAssignment;
use Illuminate\View\View;

/**
 * Citizen-safe projection for the Track Case page. Internal notes, assignment
 * reasons, instructions and organization contacts are never passed to the view.
 */
class CitizenCaseWorkflowComposer
{
    public function compose(View $view): void
    {
        $report = $view->getData()['report'] ?? null;
        if (! $report instanceof Report) {
            return;
        }

        $requests = $report->evidenceRequests()->where('status', '!=', ReportEvidenceRequest::CANCELLED)->get()
            ->map(fn (ReportEvidenceRequest $request): array => [
                'uuid' => $request->uuid,
                'title' => $request->title,
                'instructions' => $request->instructions,
                'status' => $request->status,
                'is_open' => $request->isOpen(),
                'requested_at' => $request->created_at,
                'due_date' => $request->due_date,
                'response_text' => $request->response_text,
                'response_evidence_count' => $request->response_evidence_count,
                'responded_at' => $request->responded_at,
                'version' => $request->version,
            ]);

        $assignment = $report->organizationAssignments()
            ->whereIn('status', [...ReportOrganizationAssignment::ACTIVE_STATUSES, ReportOrganizationAssignment::COMPLETED])
            ->with('organization')->first();

        $view->with('citizenWorkflow', [
            'evidenceRequests' => $requests,
            'canRespond' => $report->status === ReportStatus::NeedsInfo,
            'assignment' => $assignment === null ? null : [
                'organization' => $assignment->organization?->displayName(),
                'status' => $assignment->status,
                'assigned_at' => $assignment->assigned_at,
                'public_note' => $assignment->public_note,
                'updates' => $assignment->events()->where('visible_to_citizen', true)->get()
                    ->map(fn ($event): array => ['note' => $event->note, 'status' => $event->to_status, 'created_at' => $event->created_at]),
            ],
        ]);
    }
}
