<?php

namespace App\Services;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Later case progress is separate from the initial verification decision. */
class AdminReportLifecycleService extends AdminReportStatusTransitionService
{
    /** @return list<ReportStatus> */
    public function availableTransitions(ReportStatus $status): array
    {
        return match ($status) {
            ReportStatus::Verified => [ReportStatus::ActionTaken],
            ReportStatus::ActionTaken => [ReportStatus::Closed],
            default => [],
        };
    }

    protected function requiresRevision(): bool
    {
        return true;
    }

    /** @return list<CaseStage> */
    public function availableCaseTransitions(Report $report): array
    {
        if ($report->isDraft() || in_array($report->status, [ReportStatus::Rejected, ReportStatus::Closed], true)) {
            return [];
        }

        return match ($report->effectiveCaseStage()) {
            CaseStage::Received => $report->status === ReportStatus::UnderReview ? [CaseStage::Verified] : [],
            // Retain the established direct action route while making an
            // explicit investigation event available for new case progress.
            CaseStage::Verified => $report->status === ReportStatus::Verified ? [CaseStage::UnderInvestigation, CaseStage::ActionTaken] : [],
            CaseStage::UnderInvestigation => $report->status === ReportStatus::Verified ? [CaseStage::ActionTaken] : [],
            CaseStage::ActionTaken => $report->status === ReportStatus::ActionTaken ? [CaseStage::Closed] : [],
            default => [],
        };
    }

    public function caseRevision(Report $report): string
    {
        return hash('sha256', implode('|', [
            $report->getKey(),
            $report->status->value,
            $report->effectiveCaseStage()?->value ?? '',
            (int) $report->case_stage_version,
            $report->statusHistories()->max('id') ?? 0,
        ]));
    }

    public function transitionCase(
        Report $report,
        User $administrator,
        CaseStage $newStage,
        string $explanation,
        ?string $privateNotes,
        string $expectedRevision
    ): Report {
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(__('admin.validation.admin_required'));
        }

        $explanation = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $explanation) ?? trim($explanation);
        $privateNotes = $privateNotes === null ? null : trim($privateNotes);
        if (mb_strlen($explanation) < 10 || mb_strlen($explanation) > 2000) {
            throw ValidationException::withMessages(['explanation' => __('cases.validation.explanation')]);
        }
        if ($privateNotes !== null && mb_strlen($privateNotes) > 2000) {
            throw ValidationException::withMessages(['private_notes' => __('cases.validation.private_notes')]);
        }

        $updated = DB::transaction(function () use (
            $report, $administrator, $newStage, $explanation, $privateNotes, $expectedRevision
        ): Report {
            $locked = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->isDraft()) {
                abort(404);
            }
            if (! preg_match('/^[a-f0-9]{64}$/', $expectedRevision)
                || ! hash_equals($this->caseRevision($locked), $expectedRevision)) {
                throw ValidationException::withMessages(['revision' => __('cases.validation.stale')]);
            }
            if (! in_array($newStage, $this->availableCaseTransitions($locked), true)) {
                throw ValidationException::withMessages(['case_stage' => __('cases.validation.transition')]);
            }

            if ($newStage === CaseStage::UnderInvestigation) {
                $this->recordCaseStageChange(
                    $locked, $locked->effectiveCaseStage(), $newStage, $administrator, $explanation, $privateNotes
                );

                return $locked->refresh();
            }

            // Existing services retain verification gates, workflow history,
            // and publication/evidence behavior. Their shared stage hook writes
            // exactly one case event in this same locked transaction.
            $workflow = $newStage === CaseStage::Verified
                ? app(AdminReportVerificationService::class)
                : $this;

            return $workflow->transition(
                $locked,
                $administrator,
                ReportStatus::from($newStage->value),
                $explanation,
                $workflow->revision($locked),
                $privateNotes
            );
        }, 3);

        $report->setRawAttributes($updated->getAttributes(), true);
        $report->unsetRelation('statusHistories');

        return $updated;
    }
}
