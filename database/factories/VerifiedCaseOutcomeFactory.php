<?php

namespace Database\Factories;

use App\Enums\OutcomeClassification;
use App\Enums\VerificationState;
use App\Models\Institution;
use App\Models\VerifiedCaseOutcome;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<VerifiedCaseOutcome>
 */
class VerifiedCaseOutcomeFactory extends Factory
{
    protected $model = VerifiedCaseOutcome::class;

    public function definition(): array
    {
        return [
            'case_uuid' => (string) Str::uuid(),
            'institution_id' => Institution::factory(),
            'verification_state' => VerificationState::Verified,
            'outcome' => OutcomeClassification::Resolved,
            'effective_date' => now()->subDays(fake()->numberBetween(1, 300))->toDateString(),
            'response_days' => null,
            'review_note' => 'Synthetic fixture for testing.',
            'is_synthetic' => true,
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn () => ['outcome' => OutcomeClassification::Resolved]);
    }

    public function partiallyResolved(): static
    {
        return $this->state(fn () => ['outcome' => OutcomeClassification::PartiallyResolved]);
    }

    public function unresolved(): static
    {
        return $this->state(fn () => ['outcome' => OutcomeClassification::Unresolved]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => [
            'verification_state' => VerificationState::Unverified,
            'outcome' => OutcomeClassification::Pending,
        ]);
    }

    public function inState(VerificationState $state): static
    {
        return $this->state(fn () => ['verification_state' => $state]);
    }

    public function respondedIn(?int $days): static
    {
        return $this->state(fn () => ['response_days' => $days]);
    }
}
