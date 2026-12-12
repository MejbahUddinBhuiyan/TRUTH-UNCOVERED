<?php

namespace Database\Factories;

use App\Models\DuplicateDetectionRun;
use App\Models\Report;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DuplicateDetectionRun>
 */
class DuplicateDetectionRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'report_id' => Report::factory()->submitted(),
            'input_fingerprint' => hash('sha256', fake()->uuid()),
            'processing_status' => DuplicateDetectionRun::PENDING,
            'candidate_count' => 0,
            'match_count' => 0,
            'attempt_count' => 0,
        ];
    }

    public function failed(string $code = 'AI_UNAVAILABLE'): static
    {
        return $this->state(fn () => [
            'processing_status' => DuplicateDetectionRun::FAILED,
            'safe_error_code' => $code,
            'attempt_count' => 1,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'processing_status' => DuplicateDetectionRun::COMPLETED,
            'processed_at' => now(),
            'attempt_count' => 1,
        ]);
    }
}
