<?php

namespace App\Http\Resources\CitizenVerification;

use App\Models\CitizenVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Citizen-facing view of their own request. Explicit allowlist: no user id,
 * no reviewer identity, no internal note, no storage key or path.
 *
 * @mixin CitizenVerificationRequest
 */
class CitizenVerificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'reference' => $this->public_reference,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'citizen_feedback' => $this->citizen_feedback,
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
        ];
    }
}
