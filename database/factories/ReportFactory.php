<?php

namespace Database\Factories;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Support\Bangladesh;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $division = fake()->randomElement(Bangladesh::divisions());
        $district = fake()->randomElement(Bangladesh::districts($division));

        return [
            'uuid' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'title' => fake()->sentence(6),
            'category' => fake()->randomElement(ReportCategory::values()),
            'description' => fake()->paragraph(3),
            'incident_date' => now()->subDays(fake()->numberBetween(1, 30))->format('Y-m-d'),
            'incident_time' => '11:30',
            'division' => $division,
            'district' => $district,
            'upazila_or_location' => fake()->streetName().' Area',
            'institution_name' => 'Example Local Office (Fictional)',
            'identity_preference' => IdentityDisplayMode::Anonymous->value,
            'status' => ReportStatus::Draft->value,
            'reference' => null,
            'submitted_at' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Draft->value,
            'reference' => null,
            'submitted_at' => null,
        ]);
    }

    public function submitted(?string $reference = null): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Submitted->value,
            'reference' => $reference ?? ('TU-REP-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT)),
            'submitted_at' => now(),
        ]);
    }

    public function underReview(?string $reference = null): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::UnderReview->value,
            'reference' => $reference ?? ('TU-REP-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT)),
            'submitted_at' => now()->subDays(2),
        ]);
    }
}
