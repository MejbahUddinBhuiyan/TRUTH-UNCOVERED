<?php

namespace App\Enums;

enum ReportCategory: string
{
    case Corruption = 'Corruption';
    case Bribery = 'Bribery';
    case Harassment = 'Harassment';
    case Extortion = 'Extortion';
    case Hazard = 'Hazard';
    case LandGrabbing = 'Land Grabbing';
    case Other = 'Other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return __('report_making.categories.'.$this->value);
    }

    public function description(): string
    {
        return __('report_making.category_descriptions.'.$this->value);
    }
}
