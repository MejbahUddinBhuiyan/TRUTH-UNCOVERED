<?php

namespace App\Console\Commands;

use App\Jobs\DetectDuplicateReportsJob;
use App\Models\DuplicateDetectionRun;
use App\Models\Report;
use App\Services\DuplicateDetection\DuplicateDetectionService;
use Illuminate\Console\Command;
use Throwable;

class DuplicatesAnalyze extends Command
{
    protected $signature = 'duplicates:analyze
                            {report : Report uuid or reference (e.g. TU-REP-2026-000123)}
                            {--now : Run immediately instead of queueing}
                            {--force : Re-run even if this content was already analysed}';

    protected $description = 'Analyse one submitted report for possible duplicates';

    public function handle(DuplicateDetectionService $service): int
    {
        $key = (string) $this->argument('report');

        $report = Report::query()->where('uuid', $key)->orWhere('reference', $key)->first();

        if ($report === null) {
            $this->error('Report not found.');

            return self::FAILURE;
        }

        if ($this->option('force')) {
            DuplicateDetectionRun::query()
                ->where('report_id', $report->id)
                ->update(['processing_status' => DuplicateDetectionRun::PENDING]);
        }

        if (! $this->option('now')) {
            DetectDuplicateReportsJob::dispatch($report->id);
            $this->info('Queued. Make sure `php artisan queue:work --timeout=80` is running.');

            return self::SUCCESS;
        }

        try {
            $run = $service->analyze($report);
        } catch (Throwable $e) {
            $this->error('Analysis failed: '.($e->getMessage() ?: $e::class));

            return self::FAILURE;
        }

        $this->info("Run #{$run->id}: {$run->processing_status}, candidates={$run->candidate_count}, matches={$run->match_count}");

        return self::SUCCESS;
    }
}
