<?php

namespace App\Services\Moderation;

use App\Enums\ModerationVisibility;
use App\Models\Report;
use App\Models\User;

class ReportVisibilityService
{
    /**
     * Hide a report from public views without deleting the underlying report,
     * evidence vault records, status history, or trust score fixtures.
     *
     * @return array{previous: ModerationVisibility, current: ModerationVisibility}
     */
    public function hide(Report $report, User $administrator): array
    {
        $previous = $report->moderation_visibility ?? ModerationVisibility::Visible;

        $report->forceFill([
            'moderation_visibility' => ModerationVisibility::Hidden->value,
            'moderation_hidden_at' => now(),
            'moderation_hidden_by' => $administrator->id,
        ])->save();

        return [
            'previous' => $previous,
            'current' => ModerationVisibility::Hidden,
        ];
    }

    /**
     * Restore moderation visibility. Does NOT publish unapproved reports;
     * PublicCaseSummary::scopePubliclyVisible() still enforces all publication gates.
     *
     * @return array{previous: ModerationVisibility, current: ModerationVisibility}
     */
    public function restore(Report $report): array
    {
        $previous = $report->moderation_visibility ?? ModerationVisibility::Visible;

        $report->forceFill([
            'moderation_visibility' => ModerationVisibility::Visible->value,
            'moderation_hidden_at' => null,
            'moderation_hidden_by' => null,
        ])->save();

        return [
            'previous' => $previous,
            'current' => ModerationVisibility::Visible,
        ];
    }
}
