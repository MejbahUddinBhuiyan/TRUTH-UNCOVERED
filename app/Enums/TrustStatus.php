<?php

namespace App\Enums;

/**
 * What the public is allowed to see for an institution.
 */
enum TrustStatus: string
{
    // At least the minimum number of eligible verified cases: show the score.
    case Scored = 'scored';

    // Some eligible cases, but fewer than the minimum: show "Insufficient Data".
    case InsufficientData = 'insufficient_data';

    // No eligible verified cases at all.
    case NoData = 'no_data';
}
