<?php

namespace App\Services\Moderation;

use App\Enums\FlagReason;
use App\Enums\FlagReviewStatus;
use App\Enums\ModerationVisibility;
use App\Enums\ReportStatus;
use App\Exceptions\ModerationException;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Notifications\Moderation\FlagSubmittedNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ReportFlagService
{
    public function __construct(
        private readonly ModerationQueueService $queueService,
        private readonly RepeatOffenderService $offenderService
    ) {}

    /**
     * Resolve a report either by UUID or public-facing reference code.
     */
    public function resolveTarget(string $identifier): ?Report
    {
        return Report::query()
            ->where('uuid', $identifier)
            ->orWhere('reference', $identifier)
            ->first();
    }

    /**
     * Only publicly visible, non-draft, non-hidden reports may be flagged by citizens.
     */
    public function isEligibleForFlagging(Report $report): bool
    {
        if ($report->status === ReportStatus::Draft) {
            return false;
        }

        if (($report->moderation_visibility ?? ModerationVisibility::Visible) === ModerationVisibility::Hidden) {
            return false;
        }

        if (empty($report->reference)) {
            return false;
        }

        return PublicCaseSummary::query()
            ->publiclyVisible()
            ->where('reference', $report->reference)
            ->exists();
    }

    public function submitFlag(
        Report $report,
        User $user,
        FlagReason $reason,
        ?string $additionalDetails = null
    ): ReportFlag {
        $restriction = $this->offenderService->activeFlaggingRestriction($user);
        if ($restriction !== null) {
            throw new ModerationException(
                __('moderation.errors.flagging_restricted', [
                    'until' => $restriction->expires_at?->format('d M Y, H:i') ?? '—',
                ]),
                403,
                'FLAGGING_RESTRICTED'
            );
        }

        if (! $this->isEligibleForFlagging($report)) {
            throw new ModerationException(
                __('moderation.errors.report_unavailable'),
                404,
                'REPORT_UNAVAILABLE'
            );
        }

        if ($report->user_id === $user->id) {
            throw new ModerationException(
                __('moderation.errors.self_flag_forbidden'),
                403,
                'SELF_FLAG_FORBIDDEN'
            );
        }

        $details = is_string($additionalDetails) ? trim($additionalDetails) : null;
        if ($details === '') {
            $details = null;
        }

        try {
            $flag = DB::transaction(function () use ($report, $user, $reason, $details): ReportFlag {
                $lockToken = ReportFlag::lockTokenFor($report->id, $user->id);

                $existing = ReportFlag::query()
                    ->where('active_lock_token', $lockToken)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    throw new ModerationException(
                        __('moderation.errors.already_flagged'),
                        409,
                        'DUPLICATE_FLAG'
                    );
                }

                $created = ReportFlag::create([
                    'report_id' => $report->id,
                    'flagged_by_user_id' => $user->id,
                    'reason' => $reason->value,
                    'additional_details' => $details,
                    'review_status' => FlagReviewStatus::Pending->value,
                    'active_lock_token' => $lockToken,
                ]);

                $this->queueService->syncForReport($report, $user);

                return $created->refresh();
            }, 3);
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique') || $exception->getCode() === '23000') {
                throw new ModerationException(
                    __('moderation.errors.already_flagged'),
                    409,
                    'DUPLICATE_FLAG'
                );
            }

            throw $exception;
        }

        $user->notify(new FlagSubmittedNotification(
            $report->reference ?? $report->uuid,
            $reason->value
        ));

        return $flag;
    }

    /**
     * Return ONLY the authenticated user's own active flag status.
     *
     * @return array{has_flagged: bool, flag: ?array<string, mixed>}
     */
    public function flagStatusFor(Report $report, User $user): array
    {
        $activeFlag = ReportFlag::query()
            ->where('report_id', $report->id)
            ->where('flagged_by_user_id', $user->id)
            ->where('review_status', FlagReviewStatus::Pending->value)
            ->first();

        if ($activeFlag === null) {
            return [
                'has_flagged' => false,
                'flag' => null,
            ];
        }

        return [
            'has_flagged' => true,
            'flag' => [
                'reason' => $activeFlag->reason->value,
                'reason_label' => $activeFlag->reason->label(),
                'review_status' => $activeFlag->review_status->value,
                'created_at' => $activeFlag->created_at?->toIso8601String(),
            ],
        ];
    }
}
