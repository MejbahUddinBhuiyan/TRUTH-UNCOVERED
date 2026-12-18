<?php

namespace App\Observers;

use App\Enums\ReportStatus;
use App\Models\ReportStatusHistory;
use App\Models\User;
use App\Services\MultiAdmin\EvidenceRequestService;
use App\Services\Notifications\ReportNotificationService;

/**
 * Hooks the existing status history (written by every admin transition)
 * without changing the transition services:
 *  - closes open evidence requests when review resumes;
 *  - queues a citizen email after the transaction commits.
 */
class ReportStatusHistoryWorkflowObserver
{
    public function __construct(
        private readonly EvidenceRequestService $evidenceRequests,
        private readonly ReportNotificationService $notifications,
    ) {}

    public function created(ReportStatusHistory $history): void
    {
        $from = $history->from_status instanceof ReportStatus ? $history->from_status : ReportStatus::tryFrom((string) $history->from_status);
        $to = $history->to_status instanceof ReportStatus ? $history->to_status : ReportStatus::tryFrom((string) $history->to_status);

        if ($from === ReportStatus::NeedsInfo && $to !== ReportStatus::NeedsInfo && $history->report !== null) {
            $actor = $history->changed_by ? User::query()->find($history->changed_by) : null;
            $this->evidenceRequests->markReviewed($history->report, $actor?->isAdmin() ? $actor : null, (string) $history->note);
        }

        $this->notifications->statusChanged($history);
    }
}
