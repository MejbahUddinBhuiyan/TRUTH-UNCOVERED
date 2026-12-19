<?php

namespace App\Observers;

use App\Enums\ReportStatus;
use App\Jobs\DetectDuplicateReportsJob;
use App\Models\Report;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hooks duplicate detection onto the existing report lifecycle WITHOUT
 * editing ReportService. Runs only after the database transaction commits.
 */
class ReportDuplicateObserver
{
    public bool $afterCommit = true;

    /** Fields whose change can alter a similarity result. */
    private const TRACKED = [
        'title', 'description', 'category', 'incident_date', 'incident_time',
        'latitude', 'longitude', 'division', 'district', 'upazila_or_location',
    ];

    public function updated(Report $report): void
    {
        if (! config('duplicate_detection.enabled')) {
            return;
        }

        $justSubmitted = $report->wasChanged('status') && $report->status === ReportStatus::Submitted;
        $contentChanged = $report->isSubmitted() && $report->wasChanged(self::TRACKED);

        if (! $justSubmitted && ! $contentChanged) {
            return;
        }

        try {
            DetectDuplicateReportsJob::dispatch($report->id);
        } catch (Throwable $e) {
            // A queue problem must never break citizen report submission.
            Log::warning('duplicate.dispatch_failed', ['report_id' => $report->id, 'error' => $e::class]);
        }
    }
}
