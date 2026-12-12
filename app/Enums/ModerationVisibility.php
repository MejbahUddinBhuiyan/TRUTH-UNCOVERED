<?php

namespace App\Enums;

enum ModerationVisibility: string
{
    case Visible = 'visible';
    case Hidden = 'hidden';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return __('moderation.visibility.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Visible => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::Hidden => 'bg-rose-50 text-rose-800 border-rose-200',
        };
    }
}
