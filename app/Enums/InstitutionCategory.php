<?php

namespace App\Enums;

enum InstitutionCategory: string
{
    case PublicService = 'public_service';
    case LandOffice = 'land_office';
    case Health = 'health';
    case Education = 'education';
    case Police = 'police';
    case Utility = 'utility';
    case Transport = 'transport';
    case LocalGovernment = 'local_government';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
