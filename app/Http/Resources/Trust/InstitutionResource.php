<?php

namespace App\Http\Resources\Trust;

use App\Models\Institution;
use App\Services\Trust\PublicTrustView;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Institution
 */
class InstitutionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'category' => $this->category->value,
            'division' => $this->division,
            'district' => $this->district,
            'description' => $this->description,
            'is_active' => $this->is_active,
            // Present whenever the relation was loaded, even if no score row exists yet.
            'trust' => $this->when(
                $this->resource->relationLoaded('trustScore'),
                fn () => PublicTrustView::make($this->trustScore)
            ),
            'links' => [
                'self' => url('/api/v1/institutions/'.$this->uuid),
                'trust' => url('/api/v1/institutions/'.$this->uuid.'/trust'),
            ],
        ];
    }
}
