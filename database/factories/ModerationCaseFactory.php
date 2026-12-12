<?php

namespace Database\Factories;

use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Models\ModerationCase;
use App\Models\Report;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ModerationCase>
 */
class ModerationCaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'report_id' => Report::factory()->submitted(),
            'status' => ModerationStatus::PendingReview->value,
            'priority' => ModerationPriority::Normal->value,
            'eligible_flag_count' => 3,
            'threshold_at_creation' => 3,
            'active_lock_report_id' => null,
            'version' => 1,
            'queued_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (ModerationCase $case): void {
            if ($case->isUnresolved() && $case->report_id && $case->active_lock_report_id === null) {
                $case->active_lock_report_id = $case->report_id;
            }
        });
    }
}
