<?php

namespace App\Models;

use App\Enums\OutcomeClassification;
use App\Enums\VerificationState;
use App\Observers\VerifiedCaseOutcomeObserver;
use Database\Factories\VerifiedCaseOutcomeFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DEVELOPMENT STAND-IN for the group's real case-verification data.
 *
 * Saving or deleting a row fires VerifiedOutcomeChanged (see
 * App\Observers\VerifiedCaseOutcomeObserver), which recalculates
 * the affected institution's trust score.
 */
#[ObservedBy(VerifiedCaseOutcomeObserver::class)]
class VerifiedCaseOutcome extends Model
{
    /** @use HasFactory<VerifiedCaseOutcomeFactory> */
    use HasFactory;

    protected $fillable = [
        'case_uuid',
        'institution_id',
        'verification_state',
        'outcome',
        'effective_date',
        'response_days',
        'review_note',
        'reviewed_by',
        'is_synthetic',
    ];

    protected function casts(): array
    {
        return [
            'verification_state' => VerificationState::class,
            'outcome' => OutcomeClassification::class,
            'effective_date' => 'date',
            'response_days' => 'integer',
            'is_synthetic' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Rows the engine is allowed to count: verified AND a final outcome.
     */
    public function scopeEligible(Builder $query): Builder
    {
        return $query
            ->where('verification_state', VerificationState::Verified->value)
            ->whereIn(
                'outcome',
                array_map(
                    fn (OutcomeClassification $o) => $o->value,
                    OutcomeClassification::scorable()
                )
            );
    }

    public function isEligible(): bool
    {
        return $this->verification_state->countsTowardScore()
            && $this->outcome->isScorable();
    }
}
