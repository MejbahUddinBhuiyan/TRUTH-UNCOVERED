<?php

namespace App\Enums;

enum FlagReviewStatus: string
{
    case Pending = 'pending';
    case Upheld = 'upheld';
    case Dismissed = 'dismissed';
    case Withdrawn = 'withdrawn';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return __('moderation.flag_statuses.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-50 text-amber-800 border-amber-200',
            self::Upheld => 'bg-rose-50 text-rose-800 border-rose-200',
            self::Dismissed => 'bg-slate-100 text-slate-700 border-slate-200',
            self::Withdrawn => 'bg-slate-50 text-slate-500 border-slate-200',
        };
    }
}
