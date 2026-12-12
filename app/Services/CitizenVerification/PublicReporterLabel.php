<?php

namespace App\Services\CitizenVerification;

use App\Enums\IdentityDisplayMode;
use App\Models\Report;

/**
 * Decides the ONLY reporter text a public page may show (Member-3).
 *
 * Returns a translation key, never a name, email, id or profile link.
 * - Default, anonymous, protected alias, unknown or missing report:
 *   "Anonymous Citizen". No stable pseudonym is shown, so separate reports
 *   cannot be linked to the same person.
 * - "Verified Citizen" only when the reporter explicitly chose Verified
 *   Citizen attribution AND their badge is still valid right now. A revoked
 *   badge silently falls back to "Anonymous Citizen".
 */
class PublicReporterLabel
{
    public const ANONYMOUS = 'verification.public.anonymous_citizen';

    public const VERIFIED = 'verification.public.verified_citizen';

    public function forReference(?string $reference): string
    {
        if ($reference === null || $reference === '') {
            return self::ANONYMOUS;
        }

        $report = Report::query()
            ->where('reference', $reference)
            ->with('user:id,citizen_verified_at')
            ->first(['id', 'user_id', 'identity_preference']);

        return $this->forReport($report);
    }

    public function forReport(?Report $report): string
    {
        if ($report === null) {
            return self::ANONYMOUS;
        }

        return $report->identity_preference === IdentityDisplayMode::VerifiedCitizen
            && ($report->user?->isVerifiedCitizen() ?? false)
            ? self::VERIFIED
            : self::ANONYMOUS;
    }
}
