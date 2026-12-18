<?php

namespace App\Enums;

enum UserModerationActionType: string
{
    case Warning = 'warning';
    case TemporaryReportingRestriction = 'temporary_reporting_restriction';
    case TemporaryFlaggingRestriction = 'temporary_flagging_restriction';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isRestriction(): bool
    {
        return $this !== self::Warning;
    }

    public function label(): string
    {
        return __('moderation.user_actions.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Warning => 'bg-amber-50 text-amber-800 border-amber-200',
            self::TemporaryReportingRestriction => 'bg-rose-50 text-rose-800 border-rose-200',
            self::TemporaryFlaggingRestriction => 'bg-orange-50 text-orange-800 border-orange-200',
        };
    }
}
