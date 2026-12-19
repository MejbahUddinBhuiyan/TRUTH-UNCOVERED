<?php

namespace Database\Factories;

use App\Enums\CitizenVerificationStatus;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional, metadata-only verification requests (no image file).
 * Tests that need a real encrypted image submit through the service.
 *
 * @extends Factory<CitizenVerificationRequest>
 */
class CitizenVerificationRequestFactory extends Factory
{
    protected $model = CitizenVerificationRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => CitizenVerificationStatus::Pending,
            'active_lock' => fn (array $attributes) => $attributes['user_id'],
            'consent_version' => '2026-12-v1',
            'consented_at' => now(),
            'submitted_at' => now(),
        ];
    }

    public function status(CitizenVerificationStatus $status): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'active_lock' => fn (array $attributes) => $status->isActive() ? $attributes['user_id'] : null,
        ]);
    }
}
