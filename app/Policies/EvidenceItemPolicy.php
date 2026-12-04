<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with evidence (Member-2).
 *
 * - Only the report's owner (or an admin reviewer) can list, preview or
 *   download evidence. Everyone else gets 404, so the existence of a report's
 *   evidence is not revealed.
 * - Only the owner can upload, and only while the report is still open.
 * - Evidence can be deleted only by its uploader while the report is a
 *   draft. After submission it is locked to preserve the chain of custody.
 */
class EvidenceItemPolicy
{
    /**
     * Report states in which the owner may still add evidence.
     */
    public const OPEN_STATUSES = [
        ReportStatus::Draft,
        ReportStatus::Submitted,
        ReportStatus::UnderReview,
        ReportStatus::NeedsInfo,
    ];

    public function viewAny(User $user, Report $report): Response
    {
        return $this->canSeeReport($user, $report)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user, Report $report): Response
    {
        if ($report->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return in_array($report->status, self::OPEN_STATUSES, true)
            ? Response::allow()
            : Response::deny(__('evidence.errors.report_closed'));
    }

    public function view(User $user, EvidenceItem $evidence): Response
    {
        $report = $evidence->report;

        return $report !== null && $this->canSeeReport($user, $report)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function download(User $user, EvidenceItem $evidence): Response
    {
        return $this->view($user, $evidence);
    }

    public function delete(User $user, EvidenceItem $evidence): Response
    {
        $report = $evidence->report;

        if ($report === null || ! $this->canSeeReport($user, $report)) {
            return Response::denyAsNotFound();
        }

        if ($evidence->uploaded_by !== $user->id || $report->user_id !== $user->id) {
            return Response::deny(__('evidence.errors.not_uploader'));
        }

        return $report->isDraft()
            ? Response::allow()
            : Response::deny(__('evidence.errors.locked_after_submit'));
    }

    private function canSeeReport(User $user, Report $report): bool
    {
        return $report->user_id === $user->id || $user->isAdmin();
    }
}
