<?php

namespace App\Listeners;

use App\Events\VerifiedOutcomeChanged;
use App\Models\Institution;
use App\Services\Trust\TrustScoreRecalculator;

/**
 * Runs synchronously: the data set is small and the recalculation is
 * a single transaction. To move it onto a queue later, add
 * `implements ShouldQueue` — the recalculation is idempotent, so
 * queued retries are safe.
 *
 * Laravel discovers this listener automatically from its type-hint.
 */
class RecalculateInstitutionTrust
{
    public function __construct(
        private readonly TrustScoreRecalculator $recalculator,
    ) {}

    public function handle(VerifiedOutcomeChanged $event): void
    {
        $institution = Institution::find($event->institutionId);

        if ($institution === null) {
            return;
        }

        $this->recalculator->recalculate(
            $institution,
            $event->reason,
            $event->triggeredBy,
        );
    }
}
