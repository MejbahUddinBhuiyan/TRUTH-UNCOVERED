<?php

namespace Database\Factories;

use App\Enums\FlagReason;
use App\Enums\FlagReviewStatus;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportFlag>
 */
class ReportFlagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory()->submitted(),
            'flagged_by_user_id' => User::factory(),
            'moderation_case_id' => null,
            'reason' => fake()->randomElement(FlagReason::values()),
            'additional_details' => fake()->sentence(10),
            'review_status' => FlagReviewStatus::Pending->value,
            'active_lock_token' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (ReportFlag $flag): void {
            if ($flag->review_status === FlagReviewStatus::Pending && $flag->report_id && $flag->flagged_by_user_id && $flag->active_lock_token === null) {
                $flag->active_lock_token = ReportFlag::lockTokenFor($flag->report_id, $flag->flagged_by_user_id);
            }
        });
    }
}
