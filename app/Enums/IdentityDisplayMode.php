<?php

namespace App\Enums;

/**
 * Reporter identity display preference stored on private reports.
 *
 * Regardless of preference, public directory views and public APIs
 * never expose reporter names, emails, or account identifiers.
 */
enum IdentityDisplayMode: string
{
    case Anonymous = 'anonymous';
    case Pseudonymous = 'pseudonymous';
    case VerifiedCitizen = 'verified_citizen';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return __('report_making.identity_modes.'.$this->value.'.title');
    }

    public function description(): string
    {
        return __('report_making.identity_modes.'.$this->value.'.description');
    }
}
