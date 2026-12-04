<?php

namespace App\Http\Resources\Trust;

use App\Models\VerifiedCaseOutcome;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin only.
 *
 * @mixin VerifiedCaseOutcome
 */
class OutcomeFixtureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'case_uuid' => $this->case_uuid,
            'institution_uuid' => $this->institution?->uuid,
            'verification_state' => $this->verification_state->value,
            'outcome' => $this->outcome->value,
            'eligible' => $this->isEligible(),
            'effective_date' => $this->effective_date?->toDateString(),
            'response_days' => $this->response_days,
            'review_note' => $this->review_note,
            'is_synthetic' => $this->is_synthetic,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
