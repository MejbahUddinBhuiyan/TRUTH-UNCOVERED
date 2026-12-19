<?php

namespace Tests\Feature\Cases;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Services\AdminReportLifecycleService;
use App\Services\Reports\CaseTrackingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class CaseTrackingTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->setUpEvidenceVault();
    }

    private function report(ReportStatus $status = ReportStatus::Verified, ?CaseStage $stage = null): Report
    {
        return Report::factory()->submitted()->create([
            'status' => $status,
            'case_stage' => $stage,
            'case_stage_version' => 0,
        ])->fresh();
    }

    private function payload(Report $report, User $admin, string $stage = 'under_investigation'): array
    {
        return [
            'case_stage' => $stage,
            'explanation' => 'Fictional case progress explanation for the reporting citizen.',
            'private_notes' => 'PRIVATE-REVIEWER-NOTE-FICTIONAL-83621',
            'revision' => app(CaseTrackingService::class)->project($report, $admin)['case_revision'],
        ];
    }

    public function test_tracking_requires_an_authenticated_owner_and_references_do_not_authorize_access(): void
    {
        $report = $this->report();
        $url = route('reports.tracking', $report);
        $this->getJson($url)->assertUnauthorized();
        $other = User::factory()->create();
        $response = $this->actingAs($other)->getJson($url);
        $this->assertContains($response->status(), [403, 404]);
        $response->assertDontSee($report->reference);
        $this->getJson('/reports/'.$report->reference.'/tracking')->assertNotFound();
        $this->getJson('/reports/'.$report->id.'/tracking')->assertNotFound();

        $this->actingAs($report->user)->getJson($url)->assertOk()
            ->assertJsonPath('data.reference', $report->reference)
            ->assertJsonPath('data.case_stage', 'verified')
            ->assertJsonPath('data.report_status', 'verified')
            ->assertJsonStructure(['data' => [
                'reference', 'case_stage', 'report_status', 'submitted_at',
                'last_updated_at', 'follow_ups', 'timeline',
            ]]);
        $admin = User::factory()->admin()->create();
        $this->assertContains($this->actingAs($admin)->getJson($url)->status(), [403, 404]);
    }

    public function test_service_cannot_bypass_tracking_ownership(): void
    {
        $this->expectException(AuthorizationException::class);
        app(CaseTrackingService::class)->project($this->report(), User::factory()->create());
    }

    public function test_citizens_cannot_access_administrative_tracking_or_update_case_stages(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin);
        $url = route('admin.reports.case-stage', $report);
        $this->postJson($url, $payload)->assertUnauthorized();
        $this->getJson(route('admin.reports.tracking', $report))->assertUnauthorized();
        $this->actingAs($report->user)->postJson($url, $payload)->assertForbidden();
        $this->getJson(route('admin.reports.tracking', $report))->assertForbidden();
        $this->assertSame(0, $report->fresh()->case_stage_version);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_stage_service_independently_rejects_a_citizen(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin);
        $this->expectException(AuthorizationException::class);
        app(AdminReportLifecycleService::class)->transitionCase(
            $report, $report->user, CaseStage::UnderInvestigation,
            $payload['explanation'], $payload['private_notes'], $payload['revision']
        );
    }

    public function test_drafts_never_become_active_cases_even_if_stage_metadata_is_supplied(): void
    {
        $draft = Report::factory()->draft()->create([
            'case_stage' => CaseStage::Verified,
            'case_stage_version' => 0,
        ]);
        $this->assertNull($draft->effectiveCaseStage());
        $this->assertContains($this->actingAs($draft->user)->getJson(route('reports.tracking', $draft))->status(), [403, 404]);
        $admin = User::factory()->admin()->create();
        $this->assertContains($this->actingAs($admin)->getJson(route('admin.reports.tracking', $draft))->status(), [403, 404]);
        $response = $this->postJson(route('admin.reports.case-stage', $draft), [
            'case_stage' => 'verified', 'explanation' => 'An invalid attempt to activate an unfinished draft.',
            'revision' => str_repeat('a', 64),
        ]);
        $this->assertContains($response->status(), [403, 404]);
        $this->assertSame(ReportStatus::Draft, $draft->fresh()->status);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_citizens_cannot_spoof_case_stage_or_revision_through_existing_report_writes(): void
    {
        $draft = Report::factory()->draft()->create();
        $original = $draft->refresh()->getRawOriginal();
        $this->actingAs($draft->user)->postJson(route('reports.store'), [
            'action' => 'draft', 'title' => 'Fictional unauthorized case metadata', 'category' => 'Hazard',
            'case_stage' => 'closed', 'case_stage_version' => 999,
        ])->assertUnprocessable()->assertJsonValidationErrors(['case_stage', 'case_stage_version']);
        $this->patchJson(route('reports.update', $draft), [
            'action' => 'draft', 'title' => 'Fictional attempted stage escalation',
            'case_stage' => 'verified', 'case_stage_version' => 999,
        ])->assertUnprocessable()->assertJsonValidationErrors(['case_stage', 'case_stage_version']);
        $this->assertDatabaseCount('reports', 1);
        $this->assertSame($original, $draft->fresh()->getRawOriginal());
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public static function historicalStages(): array
    {
        return [
            'submitted' => ['submitted', 'received'],
            'pre-verification review' => ['under_review', 'received'],
            'needs information' => ['needs_info', 'received'],
            'verified' => ['verified', 'verified'],
            'action already recorded' => ['action_taken', 'action_taken'],
            'closed' => ['closed', 'closed'],
        ];
    }

    #[DataProvider('historicalStages')]
    public function test_historical_statuses_are_projected_without_fabricating_investigation_events(string $status, string $stage): void
    {
        $report = $this->report(ReportStatus::from($status));
        $original = $report->getRawOriginal();
        $this->assertSame($stage, $report->effectiveCaseStage()?->value);
        $this->actingAs($report->user)->getJson(route('reports.tracking', $report))
            ->assertOk()->assertJsonPath('data.case_stage', $stage)
            ->assertJsonPath('data.report_status', $status)
            ->assertJsonCount(1, 'data.timeline')
            ->assertJsonPath('data.timeline.0.type', 'submission');
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertDatabaseCount('admin_audit_events', 0);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public static function permittedTransitions(): array
    {
        return [
            'review verification' => ['under_review', 'received', 'verified', 'verified'],
            'start investigation' => ['verified', 'verified', 'under_investigation', 'verified'],
            'compatible direct action' => ['verified', 'verified', 'action_taken', 'action_taken'],
            'investigation action' => ['verified', 'under_investigation', 'action_taken', 'action_taken'],
            'close after action' => ['action_taken', 'action_taken', 'closed', 'closed'],
        ];
    }

    #[DataProvider('permittedTransitions')]
    public function test_permitted_stage_updates_record_public_explanation_private_note_actor_and_timestamp(
        string $status, string $from, string $to, string $resultingStatus
    ): void {
        $report = $this->report(ReportStatus::from($status), CaseStage::from($from));
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin, $to);
        $response = $this->actingAs($admin)->postJson(route('admin.reports.case-stage', $report), $payload)
            ->assertOk()->assertJsonPath('data.case_stage', $to)
            ->assertJsonPath('data.report_status', $resultingStatus);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $report->refresh();
        $this->assertSame($to, $report->case_stage->value);
        $this->assertSame(1, $report->case_stage_version);
        $event = AdminAuditEvent::query()->where('action', 'case.stage_changed')->sole();
        $this->assertSame($report->id, $event->report_id);
        $this->assertSame($report->uuid, $event->subject_id);
        $this->assertSame($report->reference, $event->subject_reference);
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($from, $event->previous_state['case_stage']);
        $this->assertSame($to, $event->new_state['case_stage']);
        $this->assertSame($payload['explanation'], $event->new_state['explanation']);
        $this->assertSame($payload['private_notes'], $event->reason);
        $this->assertNotNull($event->created_at);
        $this->assertDatabaseCount('public_case_summaries', 0);

        $citizen = $this->actingAs($report->user)->getJson(route('reports.tracking', $report))->assertOk()
            ->assertJsonCount(2, 'data.timeline')
            ->assertJsonPath('data.timeline.1.type', 'case_stage_changed')
            ->assertJsonPath('data.timeline.1.previous_stage', $from)
            ->assertJsonPath('data.timeline.1.case_stage', $to)
            ->assertJsonPath('data.timeline.1.explanation', $payload['explanation']);
        $this->assertStringNotContainsString($payload['private_notes'], $citizen->getContent());
        $this->assertStringNotContainsString($payload['private_notes'], $report->statusHistories()->pluck('note')->toJson());
    }

    public static function invalidTransitions(): array
    {
        return [
            'submitted verification skips review' => ['submitted', 'received', 'verified'],
            'received is not investigation' => ['under_review', 'received', 'under_investigation'],
            'received skips verification' => ['submitted', 'received', 'action_taken'],
            'received skips to closed' => ['submitted', 'received', 'closed'],
            'received duplicate' => ['submitted', 'received', 'received'],
            'verified skips action' => ['verified', 'verified', 'closed'],
            'verified reverse' => ['verified', 'verified', 'received'],
            'verified duplicate' => ['verified', 'verified', 'verified'],
            'investigation reversal' => ['verified', 'under_investigation', 'verified'],
            'investigation duplicate' => ['verified', 'under_investigation', 'under_investigation'],
            'investigation skips action' => ['verified', 'under_investigation', 'closed'],
            'action reversal' => ['action_taken', 'action_taken', 'under_investigation'],
            'action duplicate' => ['action_taken', 'action_taken', 'action_taken'],
            'closed terminal' => ['closed', 'closed', 'under_investigation'],
            'closed duplicate' => ['closed', 'closed', 'closed'],
            'rejected cannot be activated' => ['rejected', 'received', 'verified'],
            'under review is not a case stage' => ['verified', 'verified', 'under_review'],
        ];
    }

    #[DataProvider('invalidTransitions')]
    public function test_invalid_stage_updates_preserve_status_history_and_revision(string $status, string $from, string $to): void
    {
        $report = $this->report(ReportStatus::from($status), CaseStage::from($from));
        $admin = User::factory()->admin()->create();
        $original = $report->getRawOriginal();
        $this->actingAs($admin)->postJson(route('admin.reports.case-stage', $report), $this->payload($report, $admin, $to))
            ->assertUnprocessable();
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertDatabaseCount('admin_audit_events', 0);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_stage_updates_require_a_clear_explanation_and_current_revision(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin);
        $this->actingAs($admin);
        foreach ([
            ['explanation', null], ['explanation', 'short'], ['explanation', str_repeat(' ', 20)],
            ['explanation', str_repeat("\u{00A0}", 20)], ['explanation', str_repeat('x', 2001)],
            ['explanation', ['unexpected']], ['revision', null], ['revision', 'invalid'],
            ['private_notes', ['unexpected']],
        ] as [$field, $value]) {
            $this->postJson(route('admin.reports.case-stage', $report), [...$payload, $field => $value])
                ->assertUnprocessable();
        }
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
        $this->assertSame(0, $report->case_stage_version);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_stale_and_repeated_stage_decisions_create_no_duplicate_history(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin);
        $this->actingAs($admin)->postJson(route('admin.reports.case-stage', $report), $payload)->assertOk();
        $this->postJson(route('admin.reports.case-stage', $report), $payload)->assertUnprocessable();
        $this->postJson(route('admin.reports.case-stage', $report), [...$payload, 'case_stage' => 'action_taken'])
            ->assertUnprocessable();
        $report->refresh();
        $this->assertSame(CaseStage::UnderInvestigation, $report->effectiveCaseStage());
        $this->assertSame(1, $report->case_stage_version);
        $this->assertDatabaseCount('admin_audit_events', 1);
    }

    public static function invalidDirectServiceExplanations(): array
    {
        return [
            'case stage unicode spaces' => [true, str_repeat("\u{2003}", 10)],
            'case stage padded short text' => [true, str_repeat("\u{2003}", 10).'short'.str_repeat("\u{2003}", 10)],
            'legacy lifecycle unicode spaces' => [false, str_repeat("\u{2003}", 10)],
            'legacy lifecycle padded short text' => [false, str_repeat("\u{2003}", 10).'short'.str_repeat("\u{2003}", 10)],
        ];
    }

    #[DataProvider('invalidDirectServiceExplanations')]
    public function test_direct_services_reject_unicode_only_or_padded_short_explanations_without_writes(bool $caseStage, string $explanation): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $original = $report->getRawOriginal();
        $lifecycle = app(AdminReportLifecycleService::class);
        try {
            if ($caseStage) {
                $lifecycle->transitionCase(
                    $report, $admin, CaseStage::UnderInvestigation,
                    $explanation, null, $lifecycle->caseRevision($report)
                );
            } else {
                $lifecycle->transition(
                    $report, $admin, ReportStatus::ActionTaken,
                    $explanation, $lifecycle->revision($report)
                );
            }
            $this->fail('Expected direct-service explanation validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($caseStage ? 'explanation' : 'note', $exception->errors());
        }
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertDatabaseCount('report_status_histories', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_stage_and_workflow_updates_roll_back_if_audit_persistence_fails(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin, 'action_taken');
        $original = $report->getRawOriginal();
        AdminAuditEvent::creating(function (): void {
            throw new RuntimeException('Fictional case audit persistence failure.');
        });
        try {
            app(AdminReportLifecycleService::class)->transitionCase(
                $report, $admin, CaseStage::ActionTaken,
                $payload['explanation'], $payload['private_notes'], $payload['revision']
            );
            $this->fail('Expected audit persistence failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Fictional case audit persistence failure.', $exception->getMessage());
        } finally {
            AdminAuditEvent::flushEventListeners();
        }
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertDatabaseCount('report_status_histories', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_private_notes_and_administrator_identity_are_only_in_the_admin_projection(): void
    {
        $report = $this->report();
        $admin = User::factory()->admin()->create(['name' => 'PRIVATE-ADMIN-NAME-6249']);
        $payload = $this->payload($report, $admin);
        $this->actingAs($admin)->postJson(route('admin.reports.case-stage', $report), $payload)->assertOk();
        $this->getJson(route('admin.reports.tracking', $report))->assertOk()
            ->assertJsonPath('data.timeline.1.private_notes', $payload['private_notes'])
            ->assertJsonPath('data.timeline.1.administrator.id', $admin->id)
            ->assertJsonPath('data.timeline.1.administrator.name', $admin->name)
            ->assertJsonStructure(['data' => ['case_revision', 'allowed_case_stages']]);
        $response = $this->actingAs($report->user)->getJson(route('reports.tracking', $report))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertDontSee($payload['private_notes'])->assertDontSee($admin->name)->assertDontSee($admin->email);
        foreach (array_keys(Arr::dot($response->json('data'))) as $key) {
            $this->assertDoesNotMatchRegularExpression('/(^|\.)(private_notes|administrator|actor_id|reason|case_revision|allowed_case_stages)(\.|$)/', $key);
        }
        $this->getJson('/api/v1/reports/'.$report->uuid)->assertOk()->assertDontSee($payload['private_notes']);
        $this->get(route('reports.show', $report))->assertOk()->assertDontSee($payload['private_notes']);
    }

    public function test_timeline_uses_real_timestamps_and_deterministic_type_and_identity_ordering(): void
    {
        $base = Carbon::parse('2026-12-15 12:00:00', 'UTC');
        $this->travelTo($base);
        $report = $this->report(ReportStatus::ActionTaken, CaseStage::ActionTaken);
        $admin = User::factory()->admin()->create();
        $events = [];
        foreach (['under_investigation', 'action_taken'] as $index => $stage) {
            $events[] = AdminAuditEvent::create([
                'actor_id' => $admin->id, 'report_id' => $report->id,
                'action' => 'case.stage_changed', 'subject_type' => 'report',
                'subject_id' => $report->uuid, 'subject_reference' => $report->reference,
                'previous_state' => ['case_stage' => $index === 0 ? 'verified' : 'under_investigation'],
                'new_state' => ['case_stage' => $stage, 'explanation' => 'Fictional ordered stage explanation '.$index],
                'reason' => 'PRIVATE-ORDERED-REVIEWER-NOTE', 'created_at' => $base->copy()->addSeconds(2),
            ]);
        }
        $followUps = [];
        foreach ([0, 1] as $index) {
            $followUps[] = ReportFollowUp::create([
                'report_id' => $report->id, 'user_id' => $report->user_id,
                'content' => 'Fictional additional facts for timeline ordering '.$index,
                'idempotency_key' => (string) Str::uuid(), 'submitted_at' => $base->copy()->addSeconds(2),
            ]);
        }
        $response = $this->actingAs($report->user)->getJson(route('reports.tracking', $report))->assertOk();
        $timeline = $response->json('data.timeline');
        $this->assertSame([
            'submission:'.$report->uuid,
            'case-stage:'.$events[0]->id, 'case-stage:'.$events[1]->id,
            'follow-up:'.$followUps[0]->uuid, 'follow-up:'.$followUps[1]->uuid,
        ], array_column($timeline, 'id'));
        $this->assertSame(['submission', 'case_stage_changed', 'case_stage_changed', 'follow_up', 'follow_up'], array_column($timeline, 'type'));
        $this->assertSame($base->timestamp, Carbon::parse($timeline[0]['occurred_at'])->timestamp);
        foreach (array_slice($timeline, 1) as $entry) {
            $this->assertSame($base->copy()->addSeconds(2)->timestamp, Carbon::parse($entry['occurred_at'])->timestamp);
        }
        $this->assertSame($base->copy()->addSeconds(2)->timestamp, Carbon::parse($response->json('data.last_updated_at'))->timestamp);
        $response->assertJsonCount(2, 'data.follow_ups')->assertDontSee('PRIVATE-ORDERED-REVIEWER-NOTE');
        $this->getJson(route('reports.tracking', $report))->assertExactJson($response->json());
    }

    public function test_missing_historical_submission_timestamp_does_not_invent_a_submission_event(): void
    {
        $report = $this->report();
        $report->forceFill(['submitted_at' => null])->save();
        $this->actingAs($report->user)->getJson(route('reports.tracking', $report))->assertOk()
            ->assertJsonPath('data.submitted_at', null)->assertJsonCount(0, 'data.timeline');
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_existing_real_workflow_stage_history_retains_its_timestamps_without_inventing_investigation(): void
    {
        $base = Carbon::parse('2026-12-15 10:00:00', 'UTC');
        $this->travelTo($base);
        $report = $this->report(ReportStatus::Closed);
        $admin = User::factory()->admin()->create(['name' => 'PRIVATE-LEGACY-ADMIN-5369']);
        $histories = [];
        foreach ([
            ['submitted', 'under_review'], ['under_review', 'needs_info'],
            ['needs_info', 'under_review'], ['under_review', 'verified'],
            ['verified', 'action_taken'], ['action_taken', 'closed'],
        ] as $index => [$from, $to]) {
            $histories[] = $report->statusHistories()->create([
                'changed_by' => $admin->id, 'from_status' => $from, 'to_status' => $to,
                'note' => 'Fictional real historical explanation '.$to,
                'created_at' => $base->copy()->addSeconds($index + 1),
            ]);
        }
        $original = $report->refresh()->getRawOriginal();
        $response = $this->actingAs($report->user)->getJson(route('reports.tracking', $report))->assertOk();
        $timeline = $response->json('data.timeline');
        $this->assertSame([
            'submission:'.$report->uuid,
            'workflow-stage:'.$histories[3]->id,
            'workflow-stage:'.$histories[4]->id,
            'workflow-stage:'.$histories[5]->id,
        ], array_column($timeline, 'id'));
        $this->assertSame(['received', 'verified', 'action_taken', 'closed'], array_column($timeline, 'case_stage'));
        foreach ([1 => 3, 2 => 4, 3 => 5] as $position => $historyIndex) {
            $this->assertSame($histories[$historyIndex]->created_at->timestamp, Carbon::parse($timeline[$position]['occurred_at'])->timestamp);
            $this->assertSame($histories[$historyIndex]->note, $timeline[$position]['explanation']);
        }
        $response->assertDontSee($admin->name)->assertDontSee('under_investigation');
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertDatabaseCount('report_status_histories', 6);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_existing_verification_and_lifecycle_routes_synchronize_case_stages_without_duplicate_timeline_entries(): void
    {
        $report = $this->report(ReportStatus::UnderReview);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'Fictional report verification explanation.',
        ])->assertRedirect();
        $this->assertSame(CaseStage::Verified, $report->refresh()->case_stage);
        $this->getJson(route('admin.reports.tracking', $report))->assertOk()
            ->assertJsonCount(2, 'data.timeline');

        foreach (['action_taken' => 3, 'closed' => 4] as $status => $timelineCount) {
            $this->post(route('admin.reports.lifecycle', $report), [
                'lifecycle_status' => $status,
                'lifecycle_note' => 'Fictional compatible lifecycle explanation '.$status,
                'lifecycle_revision' => app(AdminReportLifecycleService::class)->revision($report),
            ])->assertRedirect();
            $this->assertSame($status, $report->refresh()->case_stage->value);
            $this->getJson(route('admin.reports.tracking', $report))->assertOk()
                ->assertJsonCount($timelineCount, 'data.timeline');
        }
        $this->assertDatabaseCount('report_status_histories', 3);
        $this->assertDatabaseCount('admin_audit_events', 3);
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_stage_changes_preserve_original_content_publication_and_encrypted_evidence(): void
    {
        $report = Report::factory()->draft()->create();
        $item = $this->vault()->store($report, $report->user, $this->fakePdf());
        $report->forceFill([
            'status' => ReportStatus::Verified, 'case_stage' => CaseStage::Verified,
            'reference' => 'TU-REP-2026-000777', 'submitted_at' => now(),
        ])->save();
        $summary = PublicCaseSummary::create([
            'reference' => $report->reference, 'title' => 'Fictional safe public title',
            'summary' => 'Fictional sanitized public case summary.', 'category' => $report->category->value,
            'division' => $report->division, 'approval_status' => 'approved',
            'visibility' => 'published', 'published_at' => now()->subHour(),
        ]);
        $original = $report->refresh()->getRawOriginal();
        $public = $summary->refresh()->getRawOriginal();
        $evidence = $item->refresh()->getRawOriginal();
        $ciphertext = file_get_contents($this->cipherPath($item));
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin);
        $this->actingAs($admin)->postJson(route('admin.reports.case-stage', $report), $payload)->assertOk();
        $this->assertSame(Arr::except($original, ['case_stage', 'case_stage_version', 'updated_at']),
            Arr::except($report->fresh()->getRawOriginal(), ['case_stage', 'case_stage_version', 'updated_at']));
        $this->assertSame($public, $summary->fresh()->getRawOriginal());
        $this->assertSame($evidence, $item->fresh()->getRawOriginal());
        $this->assertSame($ciphertext, file_get_contents($this->cipherPath($item)));
        $this->assertTrue($this->vault()->verifyIntegrity($item, $admin)['ok']);
        $this->actingAs($report->user)->get(route('evidence.index', $report))->assertOk();
        $this->get('/public-reports/'.$report->reference)->assertOk()
            ->assertDontSee($payload['private_notes'])->assertDontSee($payload['explanation']);
        $this->getJson('/api/v1/public/reports/'.$report->reference)->assertOk()
            ->assertDontSee($payload['private_notes'])->assertDontSee($payload['explanation']);
    }

    public function test_case_stage_endpoint_retains_csrf_protection(): void
    {
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $report = $this->report();
        $admin = User::factory()->admin()->create();
        $payload = $this->payload($report, $admin);
        $this->actingAs($admin)->withSession(['_token' => 'fictional-case-stage-token']);
        $this->postJson(route('admin.reports.case-stage', $report), $payload)->assertStatus(419);
        $this->assertDatabaseCount('admin_audit_events', 0);
        $this->postJson(route('admin.reports.case-stage', $report), [...$payload, '_token' => 'fictional-case-stage-token'])
            ->assertOk();
    }
}
