<?php

namespace App\Enums;

/**
 * How serious a verified report is. Only authorised administrators may
 * assign it. Citizens, the API and offline sync can never set it.
 */
enum ReportSeverity: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
