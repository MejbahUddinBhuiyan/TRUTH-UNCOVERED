<?php

namespace App\Enums;

/**
 * How a verified case ended.
 *
 * "Pending" means no outcome yet, so it never counts.
 * The other three are the eligible outcome classes whose
 * points are defined in config/trust.php.
 */
enum OutcomeClassification: string
{
    case Pending = 'pending';
    case Resolved = 'resolved';
    case PartiallyResolved = 'partially_resolved';
    case Unresolved = 'unresolved';

    public function isScorable(): bool
    {
        return $this !== self::Pending;
    }

    /**
     * @return list<self>
     */
    public static function scorable(): array
    {
        return [self::Resolved, self::PartiallyResolved, self::Unresolved];
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
