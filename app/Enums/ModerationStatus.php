<?php

namespace App\Enums;

enum ModerationStatus: string
{
    case PendingReview = 'pending_review';
    case UnderReview = 'under_review';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isUnresolved(): bool
    {
        return $this === self::PendingReview || $this === self::UnderReview;
    }

    public function label(): string
    {
        return __('moderation.case_statuses.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::PendingReview => 'bg-amber-50 text-amber-800 border-amber-200',
            self::UnderReview => 'bg-[#e6f4ef] text-[#07655d] border-[#bfe2d6]',
            self::Resolved => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::Dismissed => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }
}
