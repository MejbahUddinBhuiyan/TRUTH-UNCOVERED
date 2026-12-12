<?php

namespace Tests\Feature\DuplicateDetection;

use App\Enums\ReportStatus;
use App\Exceptions\DuplicateDetection\DuplicateServiceException;
use App\Jobs\DetectDuplicateReportsJob;
use App\Models\DuplicateDetectionRun;
use App\Models\DuplicateReportMatch;
use App\Models\InstitutionTrustScore;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use App\Services\DuplicateDetection\CandidateReportService;
use App\Services\DuplicateDetection\DuplicateDetectionService;
use App\Services\DuplicateDetection\DuplicateReviewService;
use App\Services\DuplicateDetection\ReportPayload;
use App\Services\Reports\ReportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\TestCase;

class DuplicateDetectionPipelineTest extends TestCase
{
    use Concerns, RefreshDatabase;

    private function validAttributes(): array
    {
        return [
            'title' => 'Road damage near fictional market',
            'category' => 'Hazard',
            'description' => 'A large pothole near the fictional market has caused several accidents.',
            'incident_date' => now()->subDay()->toDateString(),
            'incident_time' => '10:30',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila_or_location' => 'Fictional Market Area',
            'identity_preference' => 'anonymous',
        ];
    }

    public function test_submitting_a_report_queues_detection_but_drafts_do_not(): void
    {
        $this->enableDuplicates();
        Queue::fake();
        $user = User::factory()->create();

        $service = app(ReportService::class);
        $draft = $service->createDraft($user, $this->validAttributes());
        Queue::assertNothingPushed();

        $report = $service->submitReport($draft, $user);

        Queue::assertPushed(DetectDuplicateReportsJob::class, fn ($job) => $job->reportId === $report->id);
        $this->assertSame(ReportStatus::Submitted, $report->status);
    }

    public function test_detection_is_inactive_when_disabled(): void
    {
        config(['duplicate_detection.enabled' => false]);
        Queue::fake();
        $user = User::factory()->create();

        app(ReportService::class)->createAndSubmit($user, $this->validAttributes());

        Queue::assertNothingPushed();
    }

    public function test_submission_succeeds_when_ai_service_is_down_and_run_is_marked_failed(): void
    {
        $this->enableDuplicates();
        [$a] = $this->twoSubmittedReports();   // a candidate exists
        Http::fake(fn () => throw new ConnectionException('refused'));
        $user = User::factory()->create();

        $report = app(ReportService::class)->createAndSubmit($user, $this->validAttributes());

        $this->assertSame(ReportStatus::Submitted, $report->fresh()->status);
        $run = DuplicateDetectionRun::where('report_id', $report->id)->first();
        $this->assertNotNull($run);
        $this->assertSame('failed', $run->processing_status);
        $this->assertSame('AI_UNAVAILABLE', $run->safe_error_code);
        $this->assertSame(0, DuplicateReportMatch::count());
    }

    public function test_successful_detection_stores_suggestion_and_sends_only_minimal_data(): void
    {
        $this->enableDuplicates();
        $this->fakeAi();
        [$a, $b] = $this->twoSubmittedReports();

        $run = app(DuplicateDetectionService::class)->analyze($b);

        $this->assertSame('completed', $run->processing_status);
        $this->assertSame(1, $run->match_count);
        $this->assertSame('fake-model', $run->model_name);

        $match = DuplicateReportMatch::firstOrFail();
        $this->assertSame($a->id, $match->report_a_id);
        $this->assertSame($b->id, $match->report_b_id);
        $this->assertSame('pending_review', $match->review_status);
        $this->assertEqualsWithDelta(0.89, $match->overall_similarity, 0.0001);
        $this->assertSame(['SIMILAR_DESCRIPTION', 'NEARBY_GPS'], $match->match_reason_codes);

        Http::assertSent(function (Request $request) use ($b) {
            $body = json_encode($request->data());

            return $request->hasHeader('X-Internal-Key', 'test-internal-key')
                && array_keys($request['report']) === ReportPayload::FIELDS
                && array_keys($request['candidates'][0]) === ReportPayload::FIELDS
                && ! str_contains($body, 'email')
                && ! str_contains($body, 'user_id')
                && ! str_contains($body, '"reference"')
                && ! str_contains($body, 'uuid')
                && $request['report']['id'] === $b->id;
        });
    }

    public function test_invalid_ai_response_is_rejected_and_nothing_is_stored(): void
    {
        $this->enableDuplicates();
        [$a, $b] = $this->twoSubmittedReports();
        Http::fake(['ai.test/*' => Http::response([
            'model_name' => 'x', 'model_version' => 'y', 'scoring_version' => 'z',
            'matches' => [[
                'candidate_id' => $a->id, 'text_similarity' => 1.7, 'overall_similarity' => 1.7,
                'reason_codes' => ['SIMILAR_DESCRIPTION'], 'review_recommended' => true,
            ]],
        ])]);

        try {
            app(DuplicateDetectionService::class)->analyze($b);
            $this->fail('Expected exception');
        } catch (DuplicateServiceException $e) {
            $this->assertSame('AI_BAD_RESPONSE', $e->errorCode);
        }

        $this->assertSame(0, DuplicateReportMatch::count());
        $this->assertSame('failed', DuplicateDetectionRun::first()->processing_status);
    }

    public function test_unknown_candidate_ids_and_weak_matches_are_ignored(): void
    {
        $this->enableDuplicates();
        [$a, $b] = $this->twoSubmittedReports();
        Http::fake(['ai.test/*' => Http::response([
            'model_name' => 'm', 'model_version' => 'v', 'scoring_version' => 's',
            'matches' => [
                ['candidate_id' => 999999, 'text_similarity' => 0.9, 'overall_similarity' => 0.9, 'reason_codes' => [], 'review_recommended' => true],
                ['candidate_id' => $a->id, 'text_similarity' => 0.4, 'overall_similarity' => 0.5, 'reason_codes' => [], 'review_recommended' => false],
            ],
        ])]);

        app(DuplicateDetectionService::class)->analyze($b);

        $this->assertSame(0, DuplicateReportMatch::count());
        $this->assertSame('completed', DuplicateDetectionRun::first()->processing_status);
    }

    public function test_running_the_same_job_twice_creates_no_duplicate_rows_and_one_ai_call(): void
    {
        $this->enableDuplicates();
        $this->fakeAi();
        [$a, $b] = $this->twoSubmittedReports();

        DetectDuplicateReportsJob::dispatchSync($b->id);
        DetectDuplicateReportsJob::dispatchSync($b->id);

        $this->assertSame(1, DuplicateReportMatch::count());
        $this->assertSame(1, DuplicateDetectionRun::count());
        Http::assertSentCount(1);
    }

    public function test_a_b_and_b_a_pairs_are_stored_once_in_canonical_order(): void
    {
        $this->enableDuplicates();
        $this->fakeAi();
        [$a, $b] = $this->twoSubmittedReports();
        $service = app(DuplicateDetectionService::class);

        $service->analyze($b);
        $service->analyze($a);

        $this->assertSame(1, DuplicateReportMatch::count());
        $m = DuplicateReportMatch::first();
        $this->assertLessThan($m->report_b_id, $m->report_a_id);
    }

    public function test_a_report_cannot_match_itself_and_pair_order_is_enforced(): void
    {
        $r = Report::factory()->submitted()->create();

        $this->expectException(InvalidArgumentException::class);
        DuplicateReportMatch::create([
            'report_a_id' => $r->id, 'report_b_id' => $r->id,
            'text_similarity' => 0.9, 'overall_similarity' => 0.9, 'match_reason_codes' => [],
        ]);
    }

    public function test_reversed_pair_is_rejected_by_the_model(): void
    {
        [$a, $b] = $this->twoSubmittedReports();

        $this->expectException(InvalidArgumentException::class);
        DuplicateReportMatch::create([
            'report_a_id' => $b->id, 'report_b_id' => $a->id,
            'text_similarity' => 0.9, 'overall_similarity' => 0.9, 'match_reason_codes' => [],
        ]);
    }

    public function test_database_unique_key_blocks_a_second_row_for_the_same_pair(): void
    {
        $match = DuplicateReportMatch::factory()->create();

        $this->expectException(QueryException::class);
        DuplicateReportMatch::factory()->forReports($match->reportA, $match->reportB)->create();
    }

    public function test_rerun_after_content_change_keeps_a_human_decision(): void
    {
        $this->enableDuplicates();
        $this->fakeAi(0.95);
        [$a, $b] = $this->twoSubmittedReports();
        $match = DuplicateReportMatch::factory()->forReports($a, $b)->create([
            'review_status' => DuplicateReportMatch::DISMISSED,
            'reviewed_by' => User::factory()->admin()->create()->id,
            'reviewed_at' => now(),
            'review_note' => 'Different incident, same road.',
            'overall_similarity' => 0.7100,
        ]);

        $b->update(['description' => 'Changed description that still talks about the pothole near the market.']);
        app(DuplicateDetectionService::class)->analyze($b->fresh());

        $match->refresh();
        $this->assertSame('dismissed', $match->review_status);
        $this->assertEqualsWithDelta(0.71, $match->overall_similarity, 0.0001);
        $this->assertSame('Different incident, same road.', $match->review_note);
    }

    public function test_editing_a_submitted_reports_content_queues_a_new_analysis(): void
    {
        $this->enableDuplicates();
        Queue::fake();
        [$a] = $this->twoSubmittedReports();

        $a->update(['title' => 'A completely new fictional title']);
        Queue::assertPushed(DetectDuplicateReportsJob::class, 1);

        Queue::fake();
        $a->update(['status' => ReportStatus::UnderReview->value]);   // status only
        Queue::assertNothingPushed();
    }

    public function test_candidate_selection_is_bounded_and_filters_correctly(): void
    {
        config(['duplicate_detection.candidates.limit' => 3, 'duplicate_detection.candidates.window_days' => 30]);
        $date = now()->subDays(2)->toDateString();
        $subject = Report::factory()->submitted()->create(['division' => 'Dhaka', 'incident_date' => $date, 'category' => 'Hazard']);

        $ok = Report::factory()->submitted()->create(['division' => 'Dhaka', 'incident_date' => $date, 'category' => 'Bribery']);
        $noDate = Report::factory()->submitted()->create(['division' => 'Dhaka', 'incident_date' => null]);
        $noDivision = Report::factory()->submitted()->create(['division' => null, 'incident_date' => $date]);
        $draft = Report::factory()->draft()->create(['division' => 'Dhaka', 'incident_date' => $date]);
        $otherDivision = Report::factory()->submitted()->create(['division' => 'Sylhet', 'incident_date' => $date]);
        $old = Report::factory()->submitted()->create(['division' => 'Dhaka', 'incident_date' => now()->subDays(200)->toDateString()]);
        $deleted = Report::factory()->submitted()->create(['division' => 'Dhaka', 'incident_date' => $date]);
        $deleted->delete();

        $ids = app(CandidateReportService::class)->candidatesFor($subject)->pluck('id')->all();

        $this->assertContains($ok->id, $ids);
        $this->assertContains($noDate->id, $ids);
        $this->assertContains($noDivision->id, $ids);
        foreach ([$subject, $draft, $otherDivision, $old, $deleted] as $excluded) {
            $this->assertNotContains($excluded->id, $ids);
        }
        $this->assertLessThanOrEqual(3, count($ids));
    }

    public function test_coordinates_pull_in_nearby_reports_from_another_division(): void
    {
        $date = now()->subDay()->toDateString();
        $subject = Report::factory()->submitted()->create(['division' => 'Dhaka', 'incident_date' => $date, 'latitude' => 23.80, 'longitude' => 90.40]);
        $near = Report::factory()->submitted()->create(['division' => 'Mymensingh', 'incident_date' => $date, 'latitude' => 23.85, 'longitude' => 90.45]);
        $far = Report::factory()->submitted()->create(['division' => 'Sylhet', 'incident_date' => $date, 'latitude' => 24.9, 'longitude' => 91.8]);

        $ids = app(CandidateReportService::class)->candidatesFor($subject)->pluck('id')->all();

        $this->assertContains($near->id, $ids);
        $this->assertNotContains($far->id, $ids);
    }

    public function test_failed_analysis_can_be_retried_and_then_completes(): void
    {
        $this->enableDuplicates();
        [$a, $b] = $this->twoSubmittedReports();
        Http::fake(fn () => throw new ConnectionException('refused'));

        try {
            app(DuplicateDetectionService::class)->analyze($b);
        } catch (\Throwable) {
        }
        $run = DuplicateDetectionRun::firstOrFail();
        $this->assertSame('failed', $run->processing_status);

        Http::swap(new Factory);   // AI service "comes back"
        $this->fakeAi();
        $admin = User::factory()->admin()->create();
        Queue::fake();
        $this->assertTrue(app(DuplicateReviewService::class)->retry($run, $admin));
        Queue::assertPushed(DetectDuplicateReportsJob::class);

        // The worker would now run the job; Queue::fake() stubs sync dispatch, so call the handler directly.
        (new DetectDuplicateReportsJob($b->id))->handle(app(DuplicateDetectionService::class));

        $run->refresh();
        $this->assertSame('completed', $run->processing_status);
        $this->assertSame(2, $run->attempt_count);
        $this->assertSame(1, DuplicateReportMatch::count());
    }

    public function test_detection_never_changes_report_status_publication_or_trust(): void
    {
        $this->enableDuplicates();
        $this->fakeAi(0.99);
        [$a, $b] = $this->twoSubmittedReports();
        $trustBefore = InstitutionTrustScore::count();

        app(DuplicateDetectionService::class)->analyze($b);

        $this->assertSame(ReportStatus::Submitted, $a->fresh()->status);
        $this->assertSame(ReportStatus::Submitted, $b->fresh()->status);
        $this->assertSame($trustBefore, InstitutionTrustScore::count());
        $this->assertSame(0, PublicCaseSummary::count());
        $this->assertSame(2, Report::count());
    }

    public function test_backfill_is_bounded_and_dry_run_queues_nothing(): void
    {
        Queue::fake();
        Report::factory()->submitted()->count(3)->create();
        Report::factory()->draft()->create();

        $this->artisan('duplicates:backfill', ['--dry-run' => true])->expectsOutputToContain('3 report(s)')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->artisan('duplicates:backfill', ['--limit' => 2])->assertSuccessful();
        Queue::assertPushed(DetectDuplicateReportsJob::class, 2);
    }

    public function test_analyze_command_finds_a_report_by_reference(): void
    {
        Queue::fake();
        $r = Report::factory()->submitted('TU-REP-2026-000777')->create();

        $this->artisan('duplicates:analyze', ['report' => 'TU-REP-2026-000777'])->assertSuccessful();
        Queue::assertPushed(DetectDuplicateReportsJob::class, fn ($j) => $j->reportId === $r->id);

        $this->artisan('duplicates:analyze', ['report' => 'nope'])->assertFailed();
    }

    public function test_missing_internal_key_fails_safely_without_calling_the_service(): void
    {
        $this->enableDuplicates();
        config(['duplicate_detection.service.key' => null]);
        Http::fake();
        [$a, $b] = $this->twoSubmittedReports();

        try {
            app(DuplicateDetectionService::class)->analyze($b);
        } catch (\Throwable) {
        }

        Http::assertNothingSent();
        $this->assertSame('AI_AUTH', DuplicateDetectionRun::first()->safe_error_code);
    }
}
