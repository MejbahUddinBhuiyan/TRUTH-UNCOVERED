<?php

namespace App\Enums;

/** Citizen-facing case progress is independent of pre-verification review. */
enum CaseStage: string
{
    case Received = 'received';
    case Verified = 'verified';
    case UnderInvestigation = 'under_investigation';
    case ActionTaken = 'action_taken';
    case Closed = 'closed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Read-only compatibility for records created before explicit case stages. */
    public static function fromReportStatus(ReportStatus $status): ?self
    {
        return match ($status) {
            ReportStatus::Draft => null,
            ReportStatus::Verified => self::Verified,
            ReportStatus::ActionTaken => self::ActionTaken,
            ReportStatus::Closed => self::Closed,
            default => self::Received,
        };
    }

    public function label(): string
    {
        return __('cases.stages.'.$this->value);
    }
}
