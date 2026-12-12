<?php

namespace App\Services\Moderation;

use App\Enums\FlagReviewStatus;
use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Models\AdminAuditEvent;
use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ModerationQueueService
{
    /**
     * Evaluate active eligible flags for a report and create or update its
     * unresolved moderation case. Never automatically hides the report.
     */
    public function syncForReport(Report $report, ?User $triggeredBy = null): ?ModerationCase
    {
        return DB::transaction(function () use ($report, $triggeredBy): ?ModerationCase {
            $lockedReport = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            $activeFlags = ReportFlag::query()
                ->where('report_id', $lockedReport->id)
                ->where('review_status', FlagReviewStatus::Pending->value)
                ->lockForUpdate()
                ->get();

            $eligibleCount = $activeFlags->pluck('flagged_by_user_id')->unique()->count();
            $hasUrgentReason = $activeFlags->contains(fn (ReportFlag $flag) => $flag->reason->isUrgent());

            $threshold = max(1, (int) config('moderation.queue_threshold', 3));
            $highThreshold = max($threshold, (int) config('moderation.high_priority_threshold', 5));

            $targetPriority = match (true) {
                $hasUrgentReason => ModerationPriority::Urgent,
                $eligibleCount >= $highThreshold => ModerationPriority::High,
                default => ModerationPriority::Normal,
            };

            $existingCase = ModerationCase::query()
                ->where('report_id', $lockedReport->id)
                ->whereNotNull('active_lock_report_id')
                ->lockForUpdate()
                ->first();

            if ($existingCase !== null) {
                $newPriority = $targetPriority->rank() > $existingCase->priority->rank()
                    ? $targetPriority
                    : $existingCase->priority;

                $existingCase->forceFill([
                    'eligible_flag_count' => $eligibleCount,
                    'priority' => $newPriority->value,
                ])->save();

                ReportFlag::query()
                    ->where('report_id', $lockedReport->id)
                    ->where('review_status', FlagReviewStatus::Pending->value)
                    ->whereNull('moderation_case_id')
                    ->update(['moderation_case_id' => $existingCase->id]);

                return $existingCase->refresh();
            }

            if (! $hasUrgentReason && $eligibleCount < $threshold) {
                return null;
            }

            $case = ModerationCase::create([
                'report_id' => $lockedReport->id,
                'status' => ModerationStatus::PendingReview->value,
                'priority' => $targetPriority->value,
                'eligible_flag_count' => $eligibleCount,
                'threshold_at_creation' => $hasUrgentReason ? 1 : $threshold,
                'active_lock_report_id' => $lockedReport->id,
                'queued_at' => now(),
            ]);

            ReportFlag::query()
                ->where('report_id', $lockedReport->id)
                ->where('review_status', FlagReviewStatus::Pending->value)
                ->update(['moderation_case_id' => $case->id]);

            AdminAuditEvent::create([
                'actor_id' => $triggeredBy?->id,
                'report_id' => $lockedReport->id,
                'action' => 'moderation.case_queued',
                'subject_type' => 'moderation_case',
                'subject_id' => $case->uuid,
                'subject_reference' => $lockedReport->reference ?? $lockedReport->uuid,
                'previous_state' => null,
                'new_state' => [
                    'status' => $case->status->value,
                    'priority' => $case->priority->value,
                    'eligible_flag_count' => $eligibleCount,
                ],
                'reason' => $hasUrgentReason
                    ? 'Urgent safety or privacy concern queued for immediate administrative review.'
                    : "Reached moderation queue threshold ({$eligibleCount} eligible flags).",
                'created_at' => now(),
            ]);

            return $case;
        }, 3);
    }
}
