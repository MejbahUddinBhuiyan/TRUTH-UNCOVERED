<?php

namespace App\Jobs;

use App\Models\Report;
use App\Services\DuplicateDetection\DuplicateDetectionService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class DetectDuplicateReportsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    public int $timeout;

    public int $uniqueFor;

    public function __construct(public readonly int $reportId)
    {
        $cfg = config('duplicate_detection.queue');
        $this->tries = $cfg['tries'];
        $this->timeout = $cfg['timeout'];
        $this->uniqueFor = $cfg['unique_for'];
        $this->onQueue($cfg['name']);
    }

    /** One analysis per report at a time (concurrent job protection). */
    public function uniqueId(): string
    {
        return 'duplicate-detect-'.$this->reportId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return config('duplicate_detection.queue.backoff');
    }

    public function handle(DuplicateDetectionService $service): void
    {
        $report = Report::query()->find($this->reportId);

        if ($report === null) {
            return;
        }

        $service->analyze($report);
    }

    public function failed(Throwable $e): void
    {
        app(DuplicateDetectionService::class)->markFailed($this->reportId, $e);
    }
}
