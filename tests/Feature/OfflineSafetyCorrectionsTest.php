<?php

namespace Tests\Feature;

use App\Enums\EvidenceAccessAction;
use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Models\User;
use App\Services\OfflineWorkspaceService;
use App\Services\Reports\ReportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class OfflineSafetyCorrectionsTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvidenceVault();
    }

    private function input(User $user, array $attachments = []): array
    {
        return [
            'owner' => (string) $user->id, 'client_uuid' => (string) Str::uuid(),
            'client_version' => 1, 'expected_server_version' => null, 'sync_authorized' => true,
            'payload' => [
                'title' => 'Fictional corrected reporting concern',
                'description' => 'Fictional regression description for isolated correction tests.',
                'category' => 'Hazard', 'incident_date' => '2026-11-15',
                'division' => 'Dhaka', 'district' => 'Dhaka', 'identity_preference' => 'anonymous',
            ],
            'attachments' => $attachments,
        ];
    }

    private function metadata(UploadedFile $file, ?string $type = null): array
    {
        return [
            'id' => (string) Str::uuid(), 'name' => $file->getClientOriginalName(),
            'type' => $type ?? $file->getMimeType(), 'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ];
    }

    public function test_sensitive_database_write_failure_logs_only_safe_diagnostics(): void
    {
        $handler = new TestHandler;
        Log::swap(new \Illuminate\Log\Logger(new Logger('synthetic-correction', [$handler])));
        $user = User::factory()->create();
        $data = $this->input($user);
        $data['payload']['description'] = 'FICTIONAL_PRIVATE_REPORT_MARKER_6219 sensitive test narrative';
        // Real SQLite write rejection produces QueryException with report bindings.
        DB::unprepared("CREATE TRIGGER correction_reject_report BEFORE INSERT ON reports BEGIN SELECT RAISE(ABORT, 'synthetic write failure'); END");
        try {
            $response = $this->actingAs($user)->postJson(route('reports.offline-api.sync'), $data)
                ->assertStatus(500)->assertJsonPath('code', 'SERVER_ERROR')
                ->assertHeader('X-Correlation-ID');
        } finally {
            DB::unprepared('DROP TRIGGER correction_reject_report');
        }
        $records = $handler->getRecords();
        $this->assertCount(1, $records);
        $serialized = json_encode($records, JSON_THROW_ON_ERROR);
        foreach (['FICTIONAL_PRIVATE_REPORT_MARKER_6219', 'insert into', 'synthetic write failure', 'bindings', 'password'] as $private) {
            $this->assertStringNotContainsString($private, strtolower($private) === $private ? strtolower($serialized) : $serialized);
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        $this->assertSame('DATABASE_OPERATION_FAILED', $records[0]['context']['safe_code']);
        $this->assertSame(QueryException::class, $records[0]['context']['category']);
        $this->assertTrue(Str::isUuid($records[0]['context']['correlation_id']));
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_rejected_first_attachment_can_be_replaced_before_evidence_acceptance(): void
    {
        $user = User::factory()->create();
        $bad = $this->fakeDisguisedScript();
        $badMeta = $this->metadata($bad, 'image/jpeg');
        $data = $this->input($user, [$badMeta]);
        $this->actingAs($user)->postJson(route('reports.offline-api.sync'), $data)
            ->assertCreated()->assertJsonPath('data.evidence_accepted', false)
            ->assertJsonPath('data.attachments_mutable', true);
        $this->post(route('reports.offline-api.attachment', [$data['client_uuid'], $badMeta['id']]), [
            'owner' => $data['owner'], 'client_version' => 1, 'file' => $bad,
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->postJson(route('reports.offline-api.state', $data['client_uuid']), ['owner' => $data['owner']])
            ->assertOk()->assertJsonPath('data.attachments_mutable', true)
            ->assertJsonPath('data.attachments.0.uploaded', false);
        $good = $this->fakePdf('corrected-fictional.pdf');
        $goodMeta = $this->metadata($good);
        $data['client_version'] = 2;
        $data['expected_server_version'] = 1;
        $data['attachments'] = [$goodMeta];
        $this->postJson(route('reports.offline-api.sync'), $data)->assertOk();
        $this->post(route('reports.offline-api.attachment', [$data['client_uuid'], $goodMeta['id']]), [
            'owner' => $data['owner'], 'client_version' => 2, 'file' => $good,
        ], ['Accept' => 'application/json'])->assertCreated();
        // An unknown/lost upload response is resolved from authoritative state.
        $this->postJson(route('reports.offline-api.state', $data['client_uuid']), ['owner' => $data['owner']])
            ->assertOk()->assertJsonPath('data.evidence_accepted', true)
            ->assertJsonPath('data.attachments_mutable', false)
            ->assertJsonPath('data.attachments.0.uploaded', true);
        $this->postJson(route('reports.offline-api.submit', $data['client_uuid']), [
            'owner' => $data['owner'], 'client_version' => 2, 'confirmed' => false,
        ])->assertUnprocessable();
        $this->postJson(route('reports.offline-api.submit', $data['client_uuid']), [
            'owner' => $data['owner'], 'client_version' => 2, 'confirmed' => true,
        ])->assertOk()->assertJsonPath('data.report_status', 'submitted');
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('evidence_items', 1);
    }

    public function test_deletion_rechecks_stale_draft_authorization_inside_transaction(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->draft()->create(['user_id' => $user->id]);
        $item = $this->vault()->store($report, $user, $this->fakePdf());
        $item->setRelation('report', $report);
        Gate::forUser($user)->authorize('delete', $item);
        app(ReportService::class)->submitReport($report, $user);
        try {
            $this->vault()->delete($item, $user);
            $this->fail('A stale draft authorization must not delete submitted evidence.');
        } catch (AuthorizationException) {
            $this->assertFalse($item->fresh()->trashed());
            $this->assertSame(ReportStatus::Submitted, $report->fresh()->status);
            $this->assertDatabaseMissing('evidence_access_logs', [
                'evidence_item_id' => $item->id, 'action' => EvidenceAccessAction::Deleted->value,
            ]);
            $this->assertTrue($this->vault()->verifyIntegrity($item)['ok']);
        }
    }

    public function test_deleted_required_evidence_prevents_offline_submission(): void
    {
        $user = User::factory()->create();
        $file = $this->fakePdf();
        $meta = $this->metadata($file);
        $data = $this->input($user, [$meta]);
        $workspace = app(OfflineWorkspaceService::class);
        $workspace->sync($user, $data);
        $workspace->uploadAttachment($user, $data['client_uuid'], $meta['id'], [
            'owner' => $data['owner'], 'client_version' => 1,
        ], $file);
        $item = EvidenceItem::sole();
        $this->vault()->delete($item, $user);
        $this->actingAs($user)->postJson(route('reports.offline-api.submit', $data['client_uuid']), [
            'owner' => $data['owner'], 'client_version' => 1, 'confirmed' => true,
        ])->assertConflict()->assertJsonPath('code', 'EVIDENCE_PENDING');
        $this->assertSame(ReportStatus::Draft, Report::sole()->status);
    }

    public function test_lost_online_post_response_reuses_exact_owned_submission(): void
    {
        $user = User::factory()->create();
        $data = $this->input($user);
        $report = app(ReportService::class)->createAndSubmit($user, [
            ...$data['payload'], 'client_draft_uuid' => $data['client_uuid'],
        ]);
        $this->actingAs($user)->postJson(route('reports.offline-api.sync'), $data)
            ->assertOk()->assertJsonPath('result', 'submitted')
            ->assertJsonPath('data.reference', $report->reference)
            ->assertJsonPath('data.submitted_at', $report->submitted_at->toIso8601String());
        $this->postJson(route('reports.offline-api.sync'), $data)
            ->assertOk()->assertJsonPath('data.report_uuid', $report->uuid);
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('report_status_histories', 2);
    }
}
