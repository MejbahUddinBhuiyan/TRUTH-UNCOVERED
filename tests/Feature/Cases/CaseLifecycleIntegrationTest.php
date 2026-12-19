<?php

namespace Tests\Feature\Cases;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Jobs\DetectDuplicateReportsJob;
use App\Models\AdminAuditEvent;
use App\Models\OfflineDraft;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Services\AdminReportVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CaseLifecycleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['duplicate_detection.enabled' => false]);
        $this->travelTo(now()->startOfSecond());
    }

    public static function submissionModes(): array
    {
        return ['ordinary online submission' => ['online'], 'confirmed offline synchronization' => ['offline']];
    }

    private function incident(): array
    {
        return [
            'title' => 'Fictional original concern for complete case lifecycle testing',
            'description' => 'Fictional complete incident description retained unchanged throughout case progress and linked follow-ups.',
            'category' => 'Hazard',
            'incident_date' => now()->subDay()->format('Y-m-d'),
            'incident_time' => '11:30',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'upazila_or_location' => 'Fictional lifecycle test location',
            'institution_id' => null,
            'institution_name' => 'Fictional original reporting office',
            'identity_preference' => 'anonymous',
        ];
    }

    private function originalSubmission(User $owner, string $mode): Report
    {
        if ($mode === 'online') {
            $response = $this->actingAs($owner)->post(route('reports.store'), [
                'action' => 'submit', ...$this->incident(),
            ]);
            $report = Report::query()->sole();
            $response->assertRedirect(route('reports.confirmation', $report))->assertSessionHasNoErrors();
        } else {
            // Reuse the established offline transfer contract; no browser storage,
            // recovery-key enrollment or attachment integration is introduced.
            $data = [
                'owner' => (string) $owner->id,
                'intended_email' => $owner->email,
                'account_id' => $owner->offlineAccountId(),
                'client_uuid' => (string) Str::uuid(),
                'client_version' => 1,
                'expected_server_version' => null,
                'sync_authorized' => true,
                'payload' => $this->incident(),
                'attachments' => [],
            ];
            $this->actingAs($owner)->postJson(route('reports.offline-api.sync'), $data)
                ->assertCreated()->assertJsonPath('data.report_status', 'draft')
                ->assertJsonPath('data.sync_complete', true)->assertJsonPath('data.reference', null);
            $this->assertNull(Report::query()->sole()->effectiveCaseStage());
            $this->travel(1)->minutes();
            $response = $this->postJson(route('reports.offline-api.submit', $data['client_uuid']), [
                ...Arr::only($data, ['owner', 'intended_email', 'account_id', 'client_version']),
                'confirmed' => true,
            ])->assertOk()->assertJsonPath('result', 'submitted')->assertJsonPath('data.report_status', 'submitted');
            $report = Report::query()->sole();
            $response->assertJsonPath('data.report_uuid', $report->uuid)->assertJsonPath('data.reference', $report->reference);
            $draft = OfflineDraft::query()->sole();
            $this->assertSame($report->id, $draft->report_id);
            $this->assertSame($report->uuid, $draft->submission_receipt['report_uuid']);
            $this->assertSame($report->reference, $draft->submission_receipt['reference']);
        }

        $this->assertSame(ReportStatus::Submitted, $report->status);
        $this->assertSame(CaseStage::Received, $report->case_stage);
        $this->assertSame(0, $report->case_stage_version);
        $this->assertNotNull($report->submitted_at);
        $this->assertMatchesRegularExpression('/^TU-REP-\d{4}-\d{6}$/', $report->reference);

        return $report->refresh();
    }

    private function citizenTracking(Report $report, User $owner, CaseStage $stage): array
    {
        $response = $this->actingAs($owner)->getJson(route('reports.tracking', $report))
            ->assertOk()->assertJsonPath('data.reference', $report->reference)
            ->assertJsonPath('data.report_uuid', $report->uuid)
            ->assertJsonPath('data.case_stage', $stage->value)
            ->assertDontSee('PRIVATE-LIFECYCLE-REVIEW');
        $data = $response->json('data');
        foreach (array_keys(Arr::dot($data)) as $key) {
            $this->assertDoesNotMatchRegularExpression(
                '/(^|\.)(private_notes|administrator|actor_id|reason|case_revision|allowed_case_stages)(\.|$)/',
                $key
            );
        }

        return $data;
    }

    private function verificationDecision(Report $report, User $administrator, ReportStatus $status, string $note): string
    {
        $this->travel(1)->minutes();
        $this->actingAs($administrator)->post(route('admin.reports.status', $report), [
            'status' => $status->value,
            'note' => $note,
            'review_revision' => app(AdminReportVerificationService::class)->revision($report->fresh()),
        ])->assertRedirect(route('admin.reports.show', $report))->assertSessionHasNoErrors();
        $this->assertSame($status, $report->fresh()->status);

        return now()->toISOString();
    }

    private function stageDecision(Report $report, User $administrator, CaseStage $stage, string $explanation): string
    {
        $projection = $this->actingAs($administrator)->getJson(route('admin.reports.tracking', $report))
            ->assertOk()->json('data');
        $this->assertContains($stage->value, $projection['allowed_case_stages']);
        $this->travel(1)->minutes();
        $this->postJson(route('admin.reports.case-stage', $report), [
            'case_stage' => $stage->value,
            'explanation' => $explanation,
            'private_notes' => 'PRIVATE-LIFECYCLE-REVIEW '.$stage->value,
            'revision' => $projection['case_revision'],
        ])->assertOk()->assertJsonPath('data.case_stage', $stage->value)
            ->assertJsonPath('data.reference', $report->reference);
        $this->assertSame($stage, $report->fresh()->effectiveCaseStage());

        return now()->toISOString();
    }

    #[DataProvider('submissionModes')]
    public function test_original_case_completes_the_full_lifecycle_with_linked_follow_up_and_private_projections(string $mode): void
    {
        $owner = User::factory()->create();
        $administrator = User::factory()->admin()->create(['name' => 'Fictional restricted lifecycle administrator']);
        $report = $this->originalSubmission($owner, $mode);
        $original = $report->getRawOriginal();
        $reference = $report->reference;
        $submittedAt = $report->submitted_at->toISOString();
        $received = $this->citizenTracking($report, $owner, CaseStage::Received);
        $this->assertCount(1, $received['timeline']);
        $this->assertSame('submission', $received['timeline'][0]['type']);
        $this->assertSame($submittedAt, $received['timeline'][0]['occurred_at']);

        $this->verificationDecision($report, $administrator, ReportStatus::UnderReview,
            'Fictional pre-verification review has started for this original report.');
        $underReview = $this->citizenTracking($report, $owner, CaseStage::Received);
        $this->assertSame('under_review', $underReview['report_status']);
        $this->assertCount(1, $underReview['timeline']);

        $verifiedExplanation = 'Fictional original incident has been verified for case follow-up.';
        $verifiedAt = $this->verificationDecision($report, $administrator, ReportStatus::Verified, $verifiedExplanation);
        $this->citizenTracking($report, $owner, CaseStage::Verified);
        $investigationExplanation = 'Fictional investigation has started and supporting information is being reviewed.';
        $investigationAt = $this->stageDecision($report, $administrator, CaseStage::UnderInvestigation, $investigationExplanation);
        $this->citizenTracking($report, $owner, CaseStage::UnderInvestigation);

        $followUp = [
            'content' => 'Fictional additional observation supplied by the owner for this same original case.',
            'idempotency_key' => (string) Str::uuid(),
        ];
        $beforeFollowUp = $report->fresh()->getRawOriginal();
        $this->travel(1)->minutes();
        $followedAt = now()->toISOString();
        config(['duplicate_detection.enabled' => true]);
        Bus::fake([DetectDuplicateReportsJob::class]);
        $receipt = $this->actingAs($owner)->postJson(route('reports.follow-ups.store', $report), $followUp)
            ->assertCreated()->assertJsonPath('data.reference', $reference)->assertJsonPath('data.created', true)
            ->assertJsonPath('data.follow_up.content', $followUp['content'])->json('data.follow_up');
        $this->assertSame($beforeFollowUp, $report->fresh()->getRawOriginal());
        $child = ReportFollowUp::query()->sole();
        $this->assertSame($report->id, $child->report_id);
        $this->assertSame($owner->id, $child->user_id);
        $this->assertSame($child->uuid, $receipt['uuid']);
        $this->assertSame($followedAt, $receipt['submitted_at']);

        $this->actingAs($administrator)->getJson(route('admin.reports.tracking', $report))
            ->assertOk()->assertJsonPath('data.reference', $reference)
            ->assertJsonPath('data.follow_ups.0.uuid', $child->uuid)
            ->assertJsonPath('data.follow_ups.0.content', $followUp['content'])
            ->assertJsonPath('data.follow_ups.0.citizen.id', $owner->id);
        $this->get(route('admin.reports.show', $report))->assertOk()->assertSee($followUp['content']);

        $actionExplanation = 'Fictional corrective action has been taken after reviewing the linked supporting information.';
        $actionAt = $this->stageDecision($report, $administrator, CaseStage::ActionTaken, $actionExplanation);
        $this->citizenTracking($report, $owner, CaseStage::ActionTaken);
        $closedExplanation = 'Fictional follow-up is complete and this original case is now closed.';
        $closedAt = $this->stageDecision($report, $administrator, CaseStage::Closed, $closedExplanation);
        $final = $this->citizenTracking($report, $owner, CaseStage::Closed);

        $this->assertSame($reference, $report->fresh()->reference);
        $this->assertSame($submittedAt, $final['submitted_at']);
        $this->assertSame($closedAt, $final['last_updated_at']);
        $this->assertFalse($final['can_submit_follow_up']);
        $this->assertSame([
            'submission', 'case_stage_changed', 'case_stage_changed', 'follow_up', 'case_stage_changed', 'case_stage_changed',
        ], array_column($final['timeline'], 'type'));
        $this->assertSame([
            'received', 'verified', 'under_investigation', 'action_taken', 'closed',
        ], array_column($final['timeline'], 'case_stage'));
        $this->assertSame([
            $submittedAt, $verifiedAt, $investigationAt, $followedAt, $actionAt, $closedAt,
        ], array_column($final['timeline'], 'occurred_at'));
        $this->assertSame([
            $verifiedExplanation, $investigationExplanation, $actionExplanation, $closedExplanation,
        ], array_column($final['timeline'], 'explanation'));
        $this->assertSame($child->uuid, $final['follow_ups'][0]['uuid']);
        $this->assertSame($followUp['content'], $final['timeline'][3]['content']);

        $this->get(route('reports.case', $report))->assertOk()->assertSee($reference)->assertSee($followUp['content'])
            ->assertDontSee('PRIVATE-LIFECYCLE-REVIEW')->assertDontSee($administrator->name);
        $this->postJson(route('reports.follow-ups.store', $report), [
            ...$followUp, 'idempotency_key' => (string) Str::uuid(),
        ])->assertConflict();
        $this->postJson(route('reports.follow-ups.store', $report), $followUp)
            ->assertOk()->assertJsonPath('data.created', false)->assertJsonPath('data.follow_up.uuid', $child->uuid);
        $this->assertSame($final['timeline'], $this->citizenTracking($report, $owner, CaseStage::Closed)['timeline']);

        $this->assertSame(ReportStatus::Closed, $report->refresh()->status);
        $this->assertSame(4, $report->case_stage_version);
        $this->assertSame(Arr::except($original, ['status', 'case_stage', 'case_stage_version', 'updated_at']),
            Arr::except($report->getRawOriginal(), ['status', 'case_stage', 'case_stage_version', 'updated_at']));
        $this->assertSame(4, AdminAuditEvent::query()->where('action', 'case.stage_changed')->count());
        $this->assertDatabaseCount('report_status_histories', 6);
        $this->assertDatabaseCount('report_follow_ups', 1);
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('offline_drafts', $mode === 'offline' ? 1 : 0);
        $this->assertDatabaseCount('evidence_items', 0);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->get(route('public-reports.show', $reference))->assertNotFound();
        Bus::assertNotDispatched(DetectDuplicateReportsJob::class);
    }
}
