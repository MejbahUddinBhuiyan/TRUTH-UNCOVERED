<?php

namespace Tests\Feature\DuplicateDetection;

use App\Enums\ReportStatus;
use App\Models\Report;
use Illuminate\Support\Facades\Http;

trait Concerns
{
    protected function enableDuplicates(): void
    {
        config([
            'duplicate_detection.enabled' => true,
            'duplicate_detection.service.key' => 'test-internal-key',
            'duplicate_detection.service.url' => 'http://ai.test',
            'duplicate_detection.service.retry_sleep_ms' => 0,
        ]);
    }

    /**
     * Fake FastAPI: every candidate gets the same overall score.
     *
     * @param  list<string>  $reasons
     */
    protected function fakeAi(float $overall = 0.89, array $reasons = ['SIMILAR_DESCRIPTION', 'NEARBY_GPS'], bool $recommended = true): void
    {
        Http::fake([
            'ai.test/api/v1/duplicates/detect' => function ($request) use ($overall, $reasons, $recommended) {
                $matches = collect($request['candidates'])->map(fn ($c) => [
                    'candidate_id' => $c['id'],
                    'text_similarity' => 0.91,
                    'location_similarity' => 0.85,
                    'distance_km' => 0.4,
                    'time_similarity' => 0.9,
                    'overall_similarity' => $overall,
                    'level' => 'possible',
                    'reason_codes' => $reasons,
                    'review_recommended' => $recommended,
                ])->values()->all();

                return Http::response([
                    'report_id' => $request['report']['id'],
                    'model_name' => 'fake-model',
                    'model_version' => 'rev-test',
                    'scoring_version' => 'hybrid-v1',
                    'matches' => $matches,
                ]);
            },
        ]);
    }

    /**
     * Two comparable submitted reports (same division, same day).
     *
     * @return array{0: Report, 1: Report}
     */
    protected function twoSubmittedReports(): array
    {
        $shared = [
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'category' => 'Hazard',
            'incident_date' => now()->subDays(2)->toDateString(),
            'status' => ReportStatus::Submitted->value,
        ];

        $a = Report::factory()->submitted()->create($shared + ['title' => 'Road damage near fictional market', 'description' => 'A large pothole near the fictional market has caused accidents.']);
        $b = Report::factory()->submitted()->create($shared + ['title' => 'Dangerous pothole beside market', 'description' => 'Vehicles crash because of a damaged road beside the fictional market.']);

        return [$a, $b];
    }
}
