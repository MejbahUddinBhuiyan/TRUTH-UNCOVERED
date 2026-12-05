<?php

namespace App\Http\Resources\Evidence;

use App\Models\EvidenceItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public shape of an evidence item. Internal ids, storage keys and wrapped
 * keys are never included.
 *
 * @mixin EvidenceItem
 */
class EvidenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'report_uuid' => $this->report?->uuid,
            'original_name' => $this->original_name,
            'description' => $this->description,
            'kind' => $this->kind->value,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'sha256' => $this->sha256,
            'has_watermark_copy' => $this->hasWatermarkCopy(),
            'encryption' => [
                'algorithm' => 'XChaCha20-Poly1305 (libsodium secretstream)',
                'version' => $this->encryption_version,
            ],
            'links' => [
                'self' => url('/api/v1/evidence/'.$this->uuid),
                'preview' => url('/api/v1/evidence/'.$this->uuid.'/preview'),
                'download' => url('/api/v1/evidence/'.$this->uuid.'/download'),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
