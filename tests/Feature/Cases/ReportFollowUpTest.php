<?php

namespace Tests\Feature\Cases;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Exceptions\ReportStateException;
use App\Jobs\DetectDuplicateReportsJob;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Services\Reports\ReportFollowUpService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    private function payload(array $changes = []): array
    {
        return [
            'content' => 'Fictional additional facts supplied by the original reporting citizen.',
            'idempotency_key' => (string) Str::uuid(),
            ...$changes,
        ];
    }

    private function endpoint(Report $report): string
    {
        return route('reports.follow-ups.store', $report);
    }

    public function test_owner_submits_linked_text_without_changing_original_report_or_triggering_ai(): void
    {
        $report = Report::factory()->submitted()->create();
        $original = $report->refresh()->getRawOriginal();
        config(['duplicate_detection.enabled' => true]);
        Bus::fake([DetectDuplicateReportsJob::class]);
        $this->travelTo(now()->startOfSecond());

        $response = $this->actingAs($report->user)->postJson($this->endpoint($report), $this->payload([
            'content' => '  Fictional follow-up with a supporting observation.  ',
        ]))->assertCreated()
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.reference', $report->reference)
            ->assertJsonPath('data.follow_up.content', 'Fictional follow-up with a supporting observation.');
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $followUp = ReportFollowUp::query()->sole();
        $this->assertTrue(Str::isUuid($followUp->uuid));
        $this->assertSame($report->getKey(), $followUp->report_id);
        $this->assertSame($report->user_id, $followUp->user_id);
        $this->assertSame(now()->toIso8601String(), $followUp->submitted_at->toIso8601String());
        $this->assertSame($followUp->uuid, $response->json('data.follow_up.uuid'));
        $response->assertJsonMissingPath('data.follow_up.user_id')
            ->assertJsonMissingPath('data.follow_up.report_id')
            ->assertJsonMissingPath('data.follow_up.idempotency_key');
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('report_status_histories', 0);
        $this->assertDatabaseCount('evidence_items', 0);
        $this->assertDatabaseCount('public_case_summaries', 0);
        Bus::assertNotDispatched(DetectDuplicateReportsJob::class);
    }

    public function test_guest_other_owner_administrator_and_reference_only_access_are_rejected(): void
    {
        $report = Report::factory()->submitted()->create();
        $payload = $this->payload();
        $this->postJson($this->endpoint($report), $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson($this->endpoint($report), $payload)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->postJson($this->endpoint($report), $payload)->assertForbidden();
        $this->actingAs($report->user)->postJson('/reports/'.$report->reference.'/follow-ups', $payload)->assertNotFound();
        $this->assertDatabaseCount('report_follow_ups', 0);
    }

    public static function unavailableReports(): array
    {
        return [
            'draft' => [ReportStatus::Draft->value],
            'closed' => [ReportStatus::Closed->value],
            'rejected' => [ReportStatus::Rejected->value],
        ];
    }

    #[DataProvider('unavailableReports')]
    public function test_new_follow_ups_are_rejected_for_draft_closed_and_rejected_reports(string $status): void
    {
        $report = Report::factory()->submitted()->create(['status' => $status]);
        $original = $report->refresh()->getRawOriginal();
        $this->actingAs($report->user)->postJson($this->endpoint($report), $this->payload())->assertConflict();
        $this->assertDatabaseCount('report_follow_ups', 0);
        $this->assertSame($original, $report->fresh()->getRawOriginal());
    }

    public function test_case_stage_closed_also_rejects_new_follow_ups_without_relying_on_report_status(): void
    {
        $report = Report::factory()->submitted()->create([
            'status' => ReportStatus::Verified,
            'case_stage' => CaseStage::Closed,
        ]);
        $this->actingAs($report->user)->postJson($this->endpoint($report), $this->payload())->assertConflict();
        $this->assertDatabaseCount('report_follow_ups', 0);
    }

    public static function incompleteSubmission(): array
    {
        return ['missing reference' => ['reference'], 'missing submission date' => ['submitted_at']];
    }

    #[DataProvider('incompleteSubmission')]
    public function test_incomplete_legacy_submission_metadata_is_not_an_active_follow_up_target(string $field): void
    {
        $report = Report::factory()->submitted()->create([$field => null]);
        $this->actingAs($report->user)->postJson($this->endpoint($report), $this->payload())->assertConflict();
        $this->assertDatabaseCount('report_follow_ups', 0);
    }

    public function test_identical_retries_return_the_original_receipt_and_conflicting_retries_do_not_overwrite_it(): void
    {
        $report = Report::factory()->submitted()->create();
        $payload = $this->payload();
        $this->actingAs($report->user)->postJson($this->endpoint($report), $payload)->assertCreated();
        $original = ReportFollowUp::query()->sole()->getRawOriginal();
        $this->postJson($this->endpoint($report), $payload)->assertOk()->assertJsonPath('data.created', false);
        $this->postJson($this->endpoint($report), [
            ...$payload, 'content' => 'Fictional different facts using an already acknowledged retry identifier.',
        ])->assertConflict();
        $this->assertDatabaseCount('report_follow_ups', 1);
        $this->assertSame($original, ReportFollowUp::query()->sole()->getRawOriginal());
    }

    public function test_retry_receipts_remain_available_after_closure_or_rejection_but_new_posts_are_blocked(): void
    {
        foreach ([ReportStatus::Closed, ReportStatus::Rejected] as $terminal) {
            $report = Report::factory()->submitted()->create();
            $payload = $this->payload();
            $this->actingAs($report->user)->postJson($this->endpoint($report), $payload)->assertCreated();
            Report::query()->whereKey($report->getKey())->update(['status' => $terminal->value]);
            $this->postJson($this->endpoint($report), $payload)->assertOk()->assertJsonPath('data.created', false);
            $this->postJson($this->endpoint($report), $this->payload())->assertConflict();
        }
        $this->assertDatabaseCount('report_follow_ups', 2);
    }

    public function test_idempotency_header_and_uuid_case_are_supported_without_cross_case_collision(): void
    {
        $owner = User::factory()->create();
        $first = Report::factory()->for($owner)->submitted()->create();
        $second = Report::factory()->for($owner)->submitted()->create();
        $key = (string) Str::uuid();
        $payload = $this->payload(['idempotency_key' => strtoupper($key)]);
        $this->actingAs($owner)->postJson($this->endpoint($first), $payload)->assertCreated();
        unset($payload['idempotency_key']);
        $this->postJson($this->endpoint($first), $payload, ['Idempotency-Key' => $key])
            ->assertOk()->assertJsonPath('data.created', false);
        $this->postJson($this->endpoint($second), $payload, ['Idempotency-Key' => $key])->assertCreated();
        $this->assertDatabaseCount('report_follow_ups', 2);
    }

    public static function invalidPayloads(): array
    {
        return [
            'missing text' => [['content' => null], 'content'],
            'short text' => [['content' => 'short'], 'content'],
            'long text' => [['content' => str_repeat('x', 10001)], 'content'],
            'array text' => [['content' => ['fictional']], 'content'],
            'whitespace text' => [['content' => "\u{00A0}\u{2003}    \n\t   "], 'content'],
            'missing key' => [['idempotency_key' => null], 'idempotency_key'],
            'invalid key' => [['idempotency_key' => 'fictional-invalid'], 'idempotency_key'],
            'array key' => [['idempotency_key' => ['fictional']], 'idempotency_key'],
            'spoofed owner' => [['user_id' => 123], 'user_id'],
            'spoofed report' => [['report_id' => 123], 'report_id'],
            'spoofed stage' => [['case_stage' => 'closed'], 'case_stage'],
            'spoofed status' => [['status' => 'verified'], 'status'],
            'spoofed publication' => [['is_public' => true], 'is_public'],
            'spoofed reviewer note' => [['private_notes' => 'Fictional private note'], 'private_notes'],
            'unsupported attachment' => [['attachments' => []], 'attachments'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_follow_up_validation_rejects_invalid_and_unsupported_input(array $changes, string $field): void
    {
        $report = Report::factory()->submitted()->create();
        $this->actingAs($report->user)->postJson($this->endpoint($report), $this->payload($changes))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('report_follow_ups', 0);
    }

    public function test_mismatched_idempotency_header_and_file_upload_are_rejected(): void
    {
        $report = Report::factory()->submitted()->create();
        $this->actingAs($report->user)->postJson($this->endpoint($report), $this->payload(), [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->post($this->endpoint($report), [
            ...$this->payload(), 'file' => UploadedFile::fake()->create('fictional.pdf', 1, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('report_follow_ups', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_actual_request_size_is_enforced_when_content_length_is_absent_or_dishonest(): void
    {
        $report = Report::factory()->submitted()->create();
        $body = json_encode($this->payload(['padding' => str_repeat('x', 65536)]), JSON_THROW_ON_ERROR);
        foreach ([null, '1'] as $declared) {
            $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
            if ($declared !== null) {
                $headers['CONTENT_LENGTH'] = $declared;
            }
            $this->actingAs($report->user)->call('POST', $this->endpoint($report), [], [], [], $headers, $body)
                ->assertStatus(413);
        }
        $this->assertDatabaseCount('report_follow_ups', 0);
    }

    public function test_multipart_file_bytes_are_capped_even_with_dishonest_content_length(): void
    {
        $report = Report::factory()->submitted()->create();
        $this->actingAs($report->user)->post($this->endpoint($report), [
            ...$this->payload(),
            'attachments' => [UploadedFile::fake()->create('fictional-oversized.pdf', 65, 'application/pdf')],
        ], ['Accept' => 'application/json', 'Content-Length' => '1'])->assertStatus(413);
        $this->assertDatabaseCount('report_follow_ups', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_service_rechecks_current_locked_ownership_instead_of_trusting_stale_report(): void
    {
        $report = Report::factory()->submitted()->create();
        $owner = $report->user;
        Report::query()->whereKey($report->getKey())->update(['user_id' => User::factory()->create()->id]);
        try {
            app(ReportFollowUpService::class)->submit($report, $owner, $this->payload());
            $this->fail('A stale owner cannot add follow-ups.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('report_follow_ups', 0);
        }
    }

    public function test_service_rechecks_terminal_state_and_enforces_validation_without_controller(): void
    {
        $report = Report::factory()->submitted()->create();
        Report::query()->whereKey($report->getKey())->update(['status' => ReportStatus::Closed->value]);
        try {
            app(ReportFollowUpService::class)->submit($report, $report->user, $this->payload());
            $this->fail('A stale nonterminal report cannot accept a new follow-up.');
        } catch (ReportStateException $exception) {
            $this->assertSame(409, $exception->statusCode);
        }
        try {
            app(ReportFollowUpService::class)->submit($report, $report->user, $this->payload(['content' => 'short']));
            $this->fail('Service callers must provide valid supporting text.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('content', $exception->errors());
        }
        $this->assertDatabaseCount('report_follow_ups', 0);
    }
}
