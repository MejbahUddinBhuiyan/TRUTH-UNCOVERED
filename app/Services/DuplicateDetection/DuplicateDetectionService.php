<?php

namespace App\Services\DuplicateDetection;

use App\Enums\ReportStatus;
use App\Exceptions\DuplicateDetection\DuplicateServiceException;
use App\Models\DuplicateDetectionRun;
use App\Models\DuplicateReportMatch;
use App\Models\Report;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

class DuplicateDetectionService
{
    public function __construct(
        private readonly CandidateReportService $candidates,
        private readonly FastApiClient $client,
    ) {}

    /**
     * Analyse one report. Safe to call twice: a completed run for the same
     * content is returned untouched and nothing is duplicated.
     */
    public function analyze(Report $report): DuplicateDetectionRun
    {
        $payload = ReportPayload::from($report);
        $run = $this->runFor($report, ReportPayload::fingerprint($payload));

        if ($report->status === ReportStatus::Draft || $report->trashed()) {
            return $this->finish($run, DuplicateDetectionRun::SKIPPED, 'NOT_ELIGIBLE');
        }

        if ($run->processing_status === DuplicateDetectionRun::COMPLETED) {
            return $run;
        }

        $run->forceFill([
            'processing_status' => DuplicateDetectionRun::PROCESSING,
            'safe_error_code' => null,
            'attempt_count' => $run->attempt_count + 1,
        ])->save();

        $candidates = $this->candidates->candidatesFor($report);

        if ($candidates->isEmpty()) {
            $run->forceFill(['candidate_count' => 0, 'match_count' => 0])->save();

            return $this->finish($run, DuplicateDetectionRun::COMPLETED);
        }

        $candidatePayloads = $candidates->map(fn (Report $c) => ReportPayload::from($c))->values()->all();

        try {
            $result = $this->client->detect($payload, $candidatePayloads);
        } catch (DuplicateServiceException $e) {
            $run->forceFill([
                'processing_status' => DuplicateDetectionRun::FAILED,
                'safe_error_code' => $e->errorCode,
                'candidate_count' => $candidates->count(),
            ])->save();

            throw $e;
        }

        $allowedIds = $candidates->pluck('id')->all();
        $stored = $this->store($report, $run, $result['matches'], $allowedIds);

        $run->forceFill([
            'candidate_count' => $candidates->count(),
            'match_count' => $stored,
            'model_name' => $result['model_name'],
            'model_version' => $result['model_version'],
            'scoring_version' => $result['scoring_version'],
        ])->save();

        return $this->finish($run, DuplicateDetectionRun::COMPLETED);
    }

    /**
     * Called by the job when every retry is exhausted.
     */
    public function markFailed(int $reportId, Throwable $e): void
    {
        $code = $e instanceof DuplicateServiceException ? $e->errorCode : DuplicateServiceException::UNKNOWN;

        DuplicateDetectionRun::query()
            ->where('report_id', $reportId)
            ->whereIn('processing_status', [DuplicateDetectionRun::PENDING, DuplicateDetectionRun::PROCESSING])
            ->update(['processing_status' => DuplicateDetectionRun::FAILED, 'safe_error_code' => $code]);
    }

    /**
     * @param  list<array<string, mixed>>  $matches
     * @param  list<int>  $allowedIds
     */
    private function store(Report $report, DuplicateDetectionRun $run, array $matches, array $allowedIds): int
    {
        $min = (float) config('duplicate_detection.store_min_overall');
        $stored = 0;

        foreach ($matches as $m) {
            $candidateId = (int) $m['candidate_id'];

            // Tampered/unknown ids, self matches and weak matches are ignored.
            if (! in_array($candidateId, $allowedIds, true) || $candidateId === $report->id) {
                continue;
            }

            if (! $m['review_recommended'] || (float) $m['overall_similarity'] < $min) {
                continue;
            }

            [$a, $b] = DuplicateReportMatch::canonicalPair($report->id, $candidateId);

            $values = [
                'detection_run_id' => $run->id,
                'text_similarity' => $m['text_similarity'],
                'location_similarity' => $m['location_similarity'] ?? null,
                'distance_km' => $m['distance_km'] ?? null,
                'time_similarity' => $m['time_similarity'] ?? null,
                'overall_similarity' => $m['overall_similarity'],
                'match_reason_codes' => array_values($m['reason_codes']),
            ];

            DB::transaction(function () use ($a, $b, $values, &$stored): void {
                $existing = DuplicateReportMatch::query()
                    ->where('report_a_id', $a)->where('report_b_id', $b)
                    ->lockForUpdate()->first();

                if ($existing !== null) {
                    // A human decision is never overwritten by automation.
                    if ($existing->review_status === DuplicateReportMatch::PENDING) {
                        $existing->fill($values)->save();
                        $stored++;
                    }

                    return;
                }

                try {
                    DuplicateReportMatch::create($values + [
                        'report_a_id' => $a,
                        'report_b_id' => $b,
                        'review_status' => DuplicateReportMatch::PENDING,
                    ]);
                    $stored++;
                } catch (QueryException) {
                    // Another worker inserted the same pair first. Unique key
                    // protected us; nothing to do.
                }
            });
        }

        return $stored;
    }

    private function runFor(Report $report, string $fingerprint): DuplicateDetectionRun
    {
        try {
            return DuplicateDetectionRun::firstOrCreate(
                ['report_id' => $report->id, 'input_fingerprint' => $fingerprint],
                ['processing_status' => DuplicateDetectionRun::PENDING],
            );
        } catch (QueryException) {
            return DuplicateDetectionRun::query()
                ->where('report_id', $report->id)
                ->where('input_fingerprint', $fingerprint)
                ->firstOrFail();
        }
    }

    private function finish(DuplicateDetectionRun $run, string $status, ?string $code = null): DuplicateDetectionRun
    {
        $run->forceFill([
            'processing_status' => $status,
            'safe_error_code' => $code,
            'processed_at' => now(),
        ])->save();

        return $run;
    }
}
