<?php

namespace App\Services;

use App\Enums\ReportStatus;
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
        ?string $expectedRevision = null
    ): Report {
        // Never trust frontend authorization alone.
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(
                __('admin.validation.admin_required')
            );
        }

        $note = trim($note);

        // Every decision must have an explanation.
        if (mb_strlen($note) < 10 || mb_strlen($note) > 2000) {
            throw ValidationException::withMessages([
                'note' => __('admin.validation.note_length'),
            ]);
        }

        $updated = DB::transaction(function () use (
            $report,
            $administrator,
            $newStatus,
            $note,
            $expectedRevision
        ): Report {
            // Reload and lock the latest database record.
            $currentReport = Report::query()
                ->whereKey($report->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $currentReport->status;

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
            $currentReport->statusHistories()->create([
                'changed_by' => $administrator->getKey(),
                'from_status' => $previousStatus,
                'to_status' => $newStatus,
                'note' => $note,
                'created_at' => now(),
            ]);

            return $currentReport->refresh();
        }, 3);

        // Callers may safely reuse the same instance for the next decision.
        $report->setRawAttributes($updated->getAttributes(), true);
        $report->unsetRelation('statusHistories');

        return $updated;
    }
}
