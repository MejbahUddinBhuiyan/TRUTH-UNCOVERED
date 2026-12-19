<?php

namespace App\Enums;

/**
 * Publication state of an institution's Verified Incident Score.
 */
enum IncidentScoreStatus: string
{
    // No eligible verified reports at all.
    case NoData = 'no_data';

    // Some eligible reports, but fewer than the privacy minimum.
    case InsufficientData = 'insufficient_data';

    // Enough eligible reports: the score may be shown publicly.
    case Scored = 'scored';
}
