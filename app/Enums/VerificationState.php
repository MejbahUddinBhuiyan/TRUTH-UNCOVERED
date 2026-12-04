<?php

namespace App\Enums;

/**
 * Where a case is in the verification workflow.
 *
 * Only VERIFIED cases can ever count toward a trust score.
 * Every other state (including an approved public summary)
 * is ignored by the scoring engine.
 */
enum VerificationState: string
{
    case Unverified = 'unverified';
    case UnderInvestigation = 'under_investigation';
    case PublicSummaryApproved = 'public_summary_approved';
    case Verified = 'verified';
    case Disputed = 'disputed';
    case Ineligible = 'ineligible';

    public function countsTowardScore(): bool
    {
        return $this === self::Verified;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
