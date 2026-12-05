<?php

namespace Database\Factories;

use App\Enums\EvidenceKind;
use App\Models\EvidenceItem;
use App\Models\Report;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Metadata-only factory for listing / policy tests. It does NOT write a
 * ciphertext file; tests that need real bytes upload through the service.
 *
 * @extends Factory<EvidenceItem>
 */
class EvidenceItemFactory extends Factory
{
    protected $model = EvidenceItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $report = Report::factory();

        return [
            'uuid' => (string) Str::uuid(),
            'report_id' => $report,
            'uploaded_by' => fn (array $attributes) => Report::find($attributes['report_id'])->user_id,
            'original_name' => 'fictional-photo-'.fake()->numberBetween(1, 999).'.jpg',
            'description' => null,
            'kind' => EvidenceKind::Image,
            'mime_type' => 'image/jpeg',
            'extension' => 'jpg',
            'size_bytes' => fake()->numberBetween(10_000, 2_000_000),
            'sha256' => hash('sha256', Str::random(32)),
            'storage_key' => bin2hex(random_bytes(32)),
            'wrapped_key' => base64_encode(random_bytes(72)),
            'key_id' => 'v1',
            'encryption_version' => 1,
        ];
    }

    public function forReport(Report $report): static
    {
        return $this->state(fn () => [
            'report_id' => $report->id,
            'uploaded_by' => $report->user_id,
        ]);
    }
}
