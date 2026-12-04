<?php

namespace App\Http\Resources\Reports;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Private representation of a citizen report (owner or authorized reviewer only).
 *
 * @mixin Report
 */
class ReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'title' => $this->title,
            'category' => $this->category?->value,
            'description' => $this->description,
            'incident_date' => $this->incident_date?->format('Y-m-d'),
            'incident_time' => $this->incident_time,
            'division' => $this->division,
            'district' => $this->district,
            'upazila_or_location' => $this->upazila_or_location,
            'institution' => $this->whenLoaded('institution', function () {
                if ($this->institution === null) {
                    return null;
                }

                return [
                    'uuid' => $this->institution->uuid,
                    'name' => $this->institution->name,
                    'division' => $this->institution->division,
                    'district' => $this->institution->district,
                ];
            }),
            'institution_name' => $this->institution_name,
            'identity_preference' => $this->identity_preference?->value,
            'status' => $this->status?->value,
            'is_editable' => $this->isEditable(),
            'is_deletable' => $this->isDeletable(),
            'client_draft_uuid' => $this->client_draft_uuid,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'timeline' => ReportStatusHistoryResource::collection(
                $this->whenLoaded('statusHistories')
            ),
        ];
    }
}
