<?php

namespace App\Observers;

use App\Events\VerifiedOutcomeChanged;
use App\Models\VerifiedCaseOutcome;
use Illuminate\Support\Facades\Auth;

class VerifiedCaseOutcomeObserver
{
    /**
     * Fields that can change a score. Editing only the review note
     * does not trigger a recalculation.
     */
    private const SCORING_FIELDS = [
        'case_uuid',
        'institution_id',
        'verification_state',
        'outcome',
        'effective_date',
        'response_days',
    ];

    public function created(VerifiedCaseOutcome $outcome): void
    {
        $this->fire($outcome->institution_id, 'outcome_created');
    }

    public function updated(VerifiedCaseOutcome $outcome): void
    {
        if (! $outcome->wasChanged(self::SCORING_FIELDS)) {
            return;
        }

        $this->fire($outcome->institution_id, 'outcome_updated');

        // Moved to another institution: the old one must be recalculated too.
        if ($outcome->wasChanged('institution_id')) {
            $this->fire((int) $outcome->getOriginal('institution_id'), 'outcome_moved_away');
        }
    }

    public function deleted(VerifiedCaseOutcome $outcome): void
    {
        $this->fire($outcome->institution_id, 'outcome_deleted');
    }

    private function fire(int $institutionId, string $reason): void
    {
        VerifiedOutcomeChanged::dispatch($institutionId, $reason, Auth::id());
    }
}
