<?php

namespace App\Models;

use App\Enums\OutcomeClassification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrustScoreContribution extends Model
{
    protected $fillable = [
        'institution_trust_score_id',
        'institution_id',
        'verified_case_outcome_id',
        'case_uuid',
        'outcome',
        'outcome_points',
        'response_days',
        'response_points',
        'calculation_version',
    ];

    protected function casts(): array
    {
        return [
            'outcome' => OutcomeClassification::class,
            'outcome_points' => 'float',
            'response_points' => 'float',
            'response_days' => 'integer',
        ];
    }

    public function trustScore(): BelongsTo
    {
        return $this->belongsTo(InstitutionTrustScore::class, 'institution_trust_score_id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function caseOutcome(): BelongsTo
    {
        return $this->belongsTo(VerifiedCaseOutcome::class, 'verified_case_outcome_id');
    }
}
