<?php

namespace App\Http\Resources\Trust;

use App\Models\TrustScoreAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin only.
 *
 * @mixin TrustScoreAuditLog
 */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'changed' => $this->changed,
            'previous_result' => $this->previous_result,
            'new_result' => $this->new_result,
            'calculation_version' => $this->calculation_version,
            'triggered_by' => $this->user?->only(['id', 'name']),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
