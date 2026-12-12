<?php

namespace App\Services;

use App\Enums\ReportStatus;

class AdminReportVerificationService extends AdminReportStatusTransitionService
{
    /**
     * Allowed status changes for administrator verification.
     *
     * Case lifecycle and public publication are separate.
     */
    private const ALLOWED_TRANSITIONS = [
        'submitted' => [
            'under_review',
        ],

        'under_review' => [
            'needs_info',
            'verified',
            'rejected',
        ],

        'needs_info' => [
            'under_review',
        ],
    ];

    /** @return list<ReportStatus> */
    public function availableTransitions(ReportStatus $status): array
    {
        return array_map(
            fn (string $value): ReportStatus => ReportStatus::from($value),
            self::ALLOWED_TRANSITIONS[$status->value] ?? []
        );
    }
}
