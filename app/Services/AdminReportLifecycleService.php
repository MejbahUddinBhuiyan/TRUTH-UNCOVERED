<?php

namespace App\Services;

use App\Enums\ReportStatus;

/** Later case progress is separate from the initial verification decision. */
class AdminReportLifecycleService extends AdminReportStatusTransitionService
{
    /** @return list<ReportStatus> */
    public function availableTransitions(ReportStatus $status): array
    {
        return match ($status) {
            ReportStatus::Verified => [ReportStatus::ActionTaken],
            ReportStatus::ActionTaken => [ReportStatus::Closed],
            default => [],
        };
    }

    protected function requiresRevision(): bool
    {
        return true;
    }
}
