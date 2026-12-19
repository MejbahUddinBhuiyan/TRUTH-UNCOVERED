<?php

namespace App\Console\Commands;

use App\Enums\ReportStatus;
use App\Jobs\DetectDuplicateReportsJob;
use App\Models\DuplicateDetectionRun;
use App\Models\Report;
use Illuminate\Console\Command;

class DuplicatesBackfill extends Command
{
    protected $signature = 'duplicates:backfill
                            {--limit=50 : Maximum reports to queue (hard cap in config)}
                            {--dry-run : Only show how many reports would be queued}';

    protected $description = 'Queue duplicate analysis for submitted reports that have never been analysed (bounded)';

    public function handle(): int
    {
        $limit = max(1, min((int) $this->option('limit'), (int) config('duplicate_detection.backfill_max')));

        $ids = Report::query()
            ->where('status', '!=', ReportStatus::Draft->value)
            ->whereNotNull('submitted_at')
            ->whereNotIn('id', DuplicateDetectionRun::query()
                ->where('processing_status', DuplicateDetectionRun::COMPLETED)
                ->select('report_id'))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$ids->count()} report(s) would be queued.");

            return self::SUCCESS;
        }

        foreach ($ids as $id) {
            DetectDuplicateReportsJob::dispatch($id);
        }

        $this->info("Queued {$ids->count()} report(s) (limit {$limit}).");

        return self::SUCCESS;
    }
}
