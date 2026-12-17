<?php

namespace App\Services;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Shared persistence protections for distinct administrator report workflows. */
abstract class AdminReportStatusTransitionService
{
    /** @return list<ReportStatus> */
    abstract public function availableTransitions(ReportStatus $status): array;

    protected function requiresRevision(): bool
    {
        return false;
    }

    /**
     * A form snapshot includes history so a return to the same status is detected.
     */
    public function revision(Report $report): string
    {
        return hash('sha256', implode('|', [
            $report->getKey(),
            $report->status->value,
            $report->effectiveCaseStage()?->value ?? '',
            (int) $report->case_stage_version,
            $report->statusHistories()->max('id') ?? 0,
        ]));
    }

    /**
     * Change the report status and record an audit history entry.
     */
    public function transition(
        Report $report,
        User $administrator,
        ReportStatus $newStatus,
        string $note,
        ?string $expectedRevision = null,
        ?string $privateNotes = null
    ): Report {
        // Never trust frontend authorization alone.
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(
                __('admin.validation.admin_required')
            );
        }

        $note = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $note) ?? trim($note);
        $privateNotes = $privateNotes === null ? null : trim($privateNotes);

        // Every decision must have an explanation.
        if (mb_strlen($note) < 10 || mb_strlen($note) > 2000) {
            throw ValidationException::withMessages([
                'note' => __('admin.validation.note_length'),
            ]);
        }
        if ($privateNotes !== null && mb_strlen($privateNotes) > 2000) {
            throw ValidationException::withMessages([
                'private_notes' => __('cases.validation.private_notes'),
            ]);
        }

        $updated = DB::transaction(function () use (
            $report,
            $administrator,
            $newStatus,
            $note,
            $expectedRevision,
            $privateNotes
        ): Report {
            // Reload and lock the latest database record.
            $currentReport = Report::query()
                ->whereKey($report->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $currentReport->status;
            $previousCaseStage = $currentReport->effectiveCaseStage();

            if (($this->requiresRevision() && $expectedRevision === null) || $previousStatus !== $report->status || (
                $expectedRevision !== null
                && ! hash_equals($this->revision($currentReport), $expectedRevision)
            )) {
                throw ValidationException::withMessages([
                    'status' => __('admin.validation.stale_review'),
                ]);
            }

            if (! in_array($newStatus, $this->availableTransitions($previousStatus), true)) {
                throw ValidationException::withMessages([
                    'status' => __('admin.validation.transition'),
                ]);
            }

            // Save the new report status.
            $currentReport->status = $newStatus;
            $currentReport->save();

            // Record who changed the status, when, and why.
            $history = $currentReport->statusHistories()->create([
                'changed_by' => $administrator->getKey(),
                'from_status' => $previousStatus,
                'to_status' => $newStatus,
                'note' => $note,
                'created_at' => now(),
            ]);

            $caseStage = match ($newStatus) {
                ReportStatus::Verified => CaseStage::Verified,
                ReportStatus::ActionTaken => CaseStage::ActionTaken,
                ReportStatus::Closed => CaseStage::Closed,
                default => null,
            };
            if ($caseStage !== null && $caseStage !== $previousCaseStage) {
                $this->recordCaseStageChange(
                    $currentReport, $previousCaseStage, $caseStage, $administrator, $note, $privateNotes, $history->getKey()
                );
            }

            return $currentReport->refresh();
        }, 3);

        // Callers may safely reuse the same instance for the next decision.
        $report->setRawAttributes($updated->getAttributes(), true);
        $report->unsetRelation('statusHistories');

        return $updated;
    }

    /** Called only with the report row locked inside the workflow transaction. */
    protected function recordCaseStageChange(
        Report $report,
        ?CaseStage $previous,
        CaseStage $next,
        User $administrator,
        string $explanation,
        ?string $privateNotes = null,
        ?int $statusHistoryId = null
    ): void {
        $previousVersion = (int) $report->case_stage_version;
        $report->case_stage = $next;
        $report->case_stage_version = $previousVersion + 1;
        $report->save();

        // Reuse the existing administrative event store. Public explanations
        // and private notes have distinct fields and explicit projections.
        AdminAuditEvent::create([
            'actor_id' => $administrator->getKey(),
            'report_id' => $report->getKey(),
            'action' => 'case.stage_changed',
            'subject_type' => 'report',
            'subject_id' => $report->uuid,
            'subject_reference' => $report->reference,
            'previous_state' => ['case_stage' => $previous?->value, 'version' => $previousVersion],
            'new_state' => [
                'case_stage' => $next->value,
                'version' => $previousVersion + 1,
                'explanation' => $explanation,
                ...($statusHistoryId === null ? [] : ['status_history_id' => $statusHistoryId]),
            ],
            'reason' => $privateNotes ?? '',
            'created_at' => now(),
        ]);
    }
}
