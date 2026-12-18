<?php

namespace App\Enums;

enum ModerationPriority: string
{
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function rank(): int
    {
        return match ($this) {
            self::Normal => 1,
            self::High => 2,
            self::Urgent => 3,
        };
    }

    public function label(): string
    {
        return __('moderation.priorities.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Normal => 'bg-slate-100 text-slate-700 border-slate-200',
            self::High => 'bg-orange-50 text-orange-800 border-orange-200',
            self::Urgent => 'bg-rose-50 text-rose-800 border-rose-200',
        };
    }
}
