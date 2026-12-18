<?php

namespace App\Enums;

enum ModerationAction: string
{
    case BeginReview = 'begin_review';
    case UpholdFlags = 'uphold_flags';
    case DismissFlags = 'dismiss_flags';
    case DismissCase = 'dismiss_case';
    case HideReport = 'hide_report';
    case RestoreReport = 'restore_report';
    case LeavePending = 'leave_pending';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<string>
     */
    public static function decisionValues(): array
    {
        return [
            self::UpholdFlags->value,
            self::DismissFlags->value,
            self::DismissCase->value,
            self::HideReport->value,
            self::RestoreReport->value,
            self::LeavePending->value,
        ];
    }

    public function label(): string
    {
        return __('moderation.actions.'.$this->value);
    }
}
