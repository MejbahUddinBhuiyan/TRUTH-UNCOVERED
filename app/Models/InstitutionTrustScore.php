<?php

namespace App\Models;

use App\Enums\TrustStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstitutionTrustScore extends Model
{
    protected $fillable = [
        'institution_id',
        'score',
        'estimate',
        'outcome_score',
        'responsiveness_score',
        'status',
        'eligible_case_count',
        'resolved_count',
        'partially_resolved_count',
        'unresolved_count',
        'response_sample_count',
        'average_response_days',
        'calculation_version',
        'calculated_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'estimate' => 'float',
            'outcome_score' => 'float',
            'responsiveness_score' => 'float',
            'average_response_days' => 'float',
            'status' => TrustStatus::class,
            'eligible_case_count' => 'integer',
            'resolved_count' => 'integer',
            'partially_resolved_count' => 'integer',
            'unresolved_count' => 'integer',
            'response_sample_count' => 'integer',
            'calculated_at' => 'datetime',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(TrustScoreContribution::class);
    }

    public function isScored(): bool
    {
        return $this->status === TrustStatus::Scored;
    }

    /**
     * Compact snapshot stored in audit logs.
     */
    public function snapshot(): array
    {
        return [
            'score' => $this->score,
            'estimate' => $this->estimate,
            'outcome_score' => $this->outcome_score,
            'responsiveness_score' => $this->responsiveness_score,
            'status' => $this->status?->value,
            'eligible_case_count' => $this->eligible_case_count,
            'resolved_count' => $this->resolved_count,
            'partially_resolved_count' => $this->partially_resolved_count,
            'unresolved_count' => $this->unresolved_count,
            'response_sample_count' => $this->response_sample_count,
            'average_response_days' => $this->average_response_days,
            'calculation_version' => $this->calculation_version,
        ];
    }
}
