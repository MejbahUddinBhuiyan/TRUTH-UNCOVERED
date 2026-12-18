<?php

namespace App\Services\Moderation;

use App\Enums\FlagReviewStatus;
use App\Enums\ModerationAction;
use App\Enums\ModerationStatus;
use App\Enums\ModerationVisibility;
use App\Exceptions\ModerationException;
use App\Models\AdminAuditEvent;
use App\Models\ModerationCase;
use App\Models\ModerationDecision;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Notifications\Moderation\ModerationOutcomeNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ModerationDecisionService
{
    public function __construct(
        private readonly ReportVisibilityService $visibilityService
    ) {}

    public function startReview(ModerationCase $case, User $administrator, int $expectedVersion): ModerationCase
    {
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(__('admin.validation.admin_required'));
        }

        return DB::transaction(function () use ($case, $administrator, $expectedVersion): ModerationCase {
            $locked = ModerationCase::query()
                ->whereKey($case->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->version !== $expectedVersion) {
                throw new ModerationException(
                    __('moderation.errors.stale_case'),
                    409,
                    'STALE_MODERATION_CASE'
                );
            }

            if ($locked->status !== ModerationStatus::PendingReview) {
                throw new ModerationException(
                    __('moderation.errors.review_already_started'),
                    409,
                    'INVALID_TRANSITION'
                );
            }

            $previous = $locked->status->value;

            $locked->forceFill([
                'status' => ModerationStatus::UnderReview->value,
                'assigned_admin_id' => $administrator->id,
                'reviewed_at' => $locked->reviewed_at ?? now(),
                'version' => $locked->version + 1,
            ])->save();

            $report = $locked->report;

            AdminAuditEvent::create([
                'actor_id' => $administrator->id,
                'report_id' => $locked->report_id,
                'action' => 'moderation.review_started',
                'subject_type' => 'moderation_case',
                'subject_id' => $locked->uuid,
                'subject_reference' => $report?->reference ?? $locked->uuid,
                'previous_state' => ['status' => $previous],
                'new_state' => ['status' => ModerationStatus::UnderReview->value],
                'reason' => __('moderation.audit.review_started_note'),
                'created_at' => now(),
            ]);

            return $locked->refresh();
        }, 3);
    }

    public function decide(
        ModerationCase $case,
        User $administrator,
        ModerationAction $action,
        string $reason,
        int $expectedVersion,
        bool $confirmViolation = false,
        ?string $violationScope = null,
        ?User $targetUser = null
    ): ModerationDecision {
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(__('admin.validation.admin_required'));
        }

        $reason = trim($reason);
        $minLen = (int) config('moderation.min_decision_reason_length', 10);
        $maxLen = (int) config('moderation.max_decision_reason_length', 2000);

        Validator::make(
            [
                'action' => $action->value,
                'reason' => $reason,
                'violation_scope' => $violationScope,
            ],
            [
                'action' => ['required', Rule::in(ModerationAction::decisionValues())],
                'reason' => ['required', 'string', "min:{$minLen}", "max:{$maxLen}"],
                'violation_scope' => ['nullable', Rule::in(['report_author', 'flag_misuse'])],
            ]
        )->validate();

        return DB::transaction(function () use (
            $case,
            $administrator,
            $action,
            $reason,
            $expectedVersion,
            $confirmViolation,
            $violationScope,
            $targetUser
        ): ModerationDecision {
            $lockedCase = ModerationCase::query()
                ->whereKey($case->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCase->version !== $expectedVersion) {
                throw new ModerationException(
                    __('moderation.errors.stale_case'),
                    409,
                    'STALE_MODERATION_CASE'
                );
            }

            $report = Report::query()
                ->whereKey($lockedCase->report_id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousCaseStatus = $lockedCase->status;
            $previousVisibility = $report->moderation_visibility ?? ModerationVisibility::Visible;
            $newVisibility = $previousVisibility;

            $auditAction = match ($action) {
                ModerationAction::UpholdFlags => 'moderation.flags_upheld',
                ModerationAction::DismissFlags => 'moderation.flags_dismissed',
                ModerationAction::DismissCase => 'moderation.case_dismissed',
                ModerationAction::HideReport => 'moderation.report_hidden',
                ModerationAction::RestoreReport => 'moderation.report_restored',
                ModerationAction::LeavePending => 'moderation.review_started',
                ModerationAction::BeginReview => 'moderation.review_started',
            };

            switch ($action) {
                case ModerationAction::DismissFlags:
                case ModerationAction::DismissCase:
                    $this->resolveFlags($lockedCase, $report, $administrator, FlagReviewStatus::Dismissed);
                    $lockedCase->forceFill([
                        'status' => ModerationStatus::Dismissed->value,
                        'assigned_admin_id' => $lockedCase->assigned_admin_id ?? $administrator->id,
                        'reviewed_at' => $lockedCase->reviewed_at ?? now(),
                        'resolved_at' => now(),
                        'active_lock_report_id' => null,
                    ]);
                    // Dismissed flags never confirm a violation.
                    $confirmViolation = false;
                    break;

                case ModerationAction::UpholdFlags:
                    $this->resolveFlags($lockedCase, $report, $administrator, FlagReviewStatus::Upheld);
                    $lockedCase->forceFill([
                        'status' => ModerationStatus::Resolved->value,
                        'assigned_admin_id' => $lockedCase->assigned_admin_id ?? $administrator->id,
                        'reviewed_at' => $lockedCase->reviewed_at ?? now(),
                        'resolved_at' => now(),
                        'active_lock_report_id' => null,
                    ]);
                    break;

                case ModerationAction::HideReport:
                    $vis = $this->visibilityService->hide($report, $administrator);
                    $newVisibility = $vis['current'];
                    $this->resolveFlags($lockedCase, $report, $administrator, FlagReviewStatus::Upheld);
                    $lockedCase->forceFill([
                        'status' => ModerationStatus::Resolved->value,
                        'assigned_admin_id' => $lockedCase->assigned_admin_id ?? $administrator->id,
                        'reviewed_at' => $lockedCase->reviewed_at ?? now(),
                        'resolved_at' => now(),
                        'active_lock_report_id' => null,
                    ]);
                    break;

                case ModerationAction::RestoreReport:
                    $vis = $this->visibilityService->restore($report);
                    $newVisibility = $vis['current'];
                    $lockedCase->forceFill([
                        'status' => ModerationStatus::Resolved->value,
                        'assigned_admin_id' => $lockedCase->assigned_admin_id ?? $administrator->id,
                        'reviewed_at' => $lockedCase->reviewed_at ?? now(),
                        'resolved_at' => now(),
                        'active_lock_report_id' => null,
                    ]);
                    $confirmViolation = false;
                    break;

                case ModerationAction::LeavePending:
                    $lockedCase->forceFill([
                        'status' => ModerationStatus::UnderReview->value,
                        'assigned_admin_id' => $lockedCase->assigned_admin_id ?? $administrator->id,
                        'reviewed_at' => $lockedCase->reviewed_at ?? now(),
                    ]);
                    $confirmViolation = false;
                    break;
            }

            $lockedCase->forceFill([
                'version' => $lockedCase->version + 1,
            ])->save();

            $resolvedTargetId = null;
            $resolvedScope = null;
            if ($confirmViolation) {
                $resolvedScope = $violationScope ?? 'report_author';
                $resolvedTargetId = $targetUser?->id ?? ($resolvedScope === 'report_author' ? $report->user_id : null);
            }

            $decision = ModerationDecision::create([
                'moderation_case_id' => $lockedCase->id,
                'report_id' => $report->id,
                'administrator_id' => $administrator->id,
                'action' => $action->value,
                'previous_visibility' => $previousVisibility->value,
                'new_visibility' => $newVisibility->value,
                'decision_reason' => $reason,
                'confirms_violation' => $confirmViolation && $resolvedTargetId !== null,
                'target_user_id' => $resolvedTargetId,
                'violation_scope' => $resolvedScope,
                'created_at' => now(),
            ]);

            AdminAuditEvent::create([
                'actor_id' => $administrator->id,
                'report_id' => $report->id,
                'action' => $auditAction,
                'subject_type' => 'moderation_case',
                'subject_id' => $lockedCase->uuid,
                'subject_reference' => $report->reference ?? $report->uuid,
                'previous_state' => [
                    'status' => $previousCaseStatus->value,
                    'visibility' => $previousVisibility->value,
                ],
                'new_state' => [
                    'status' => $lockedCase->status->value,
                    'visibility' => $newVisibility->value,
                ],
                'reason' => $reason,
                'created_at' => now(),
            ]);

            if (in_array($action, [ModerationAction::HideReport, ModerationAction::RestoreReport], true)) {
                $report->user?->notify(new ModerationOutcomeNotification(
                    $report->reference ?? $report->uuid,
                    $action->value
                ));
            }

            return $decision;
        }, 3);
    }

    private function resolveFlags(
        ModerationCase $case,
        Report $report,
        User $administrator,
        FlagReviewStatus $status
    ): void {
        ReportFlag::query()
            ->where('report_id', $report->id)
            ->where('review_status', FlagReviewStatus::Pending->value)
            ->update([
                'moderation_case_id' => $case->id,
                'review_status' => $status->value,
                'active_lock_token' => null,
                'reviewed_by' => $administrator->id,
                'reviewed_at' => now(),
            ]);
    }
}
