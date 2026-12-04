<?php

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Small display helpers for the Trust Score views (English / Bangla).
 */
class TrustDisplay
{
    private const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function division(?string $name): string
    {
        return self::translated('trust.division_names.', $name);
    }

    public static function district(?string $name): string
    {
        return self::translated('trust.district_names.', $name);
    }

    public static function category(?string $value): string
    {
        return $value ? __('trust.categories.'.$value) : '';
    }

    /**
     * Format a number, using Bangla digits when the UI is in Bangla.
     */
    public static function number(int|float|null $value, int $decimals = 0): string
    {
        if ($value === null) {
            return '—';
        }

        $text = number_format((float) $value, $decimals);

        return app()->getLocale() === 'bn'
            ? strtr($text, array_combine(range(0, 9), self::BN_DIGITS))
            : $text;
    }

    /**
     * Tailwind colour classes for a score (purely visual).
     */
    public static function scoreColour(?float $score): string
    {
        return match (true) {
            $score === null => 'bg-slate-100 text-slate-600',
            $score >= 70 => 'bg-emerald-100 text-emerald-800',
            $score >= 50 => 'bg-amber-100 text-amber-800',
            default => 'bg-rose-100 text-rose-800',
        };
    }

    private static function translated(string $prefix, ?string $name): string
    {
        if ($name === null || $name === '') {
            return '';
        }

        return app()->getLocale() === 'bn' && Lang::has($prefix.$name)
            ? __($prefix.$name)
            : $name;
    }
}
