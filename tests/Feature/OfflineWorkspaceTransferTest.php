<?php

namespace Tests\Feature;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\OfflineDraft;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class OfflineWorkspaceTransferTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    private User $citizen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvidenceVault();
        $this->citizen = User::factory()->create();
    }

    private function data(array $attachments = []): array
    {
        return [
            'owner' => (string) $this->citizen->id,
            'client_uuid' => (string) Str::uuid(),
            'client_version' => 1,
            'expected_server_version' => null,
            'sync_authorized' => true,
            'payload' => [
                'title' => 'Fictional offline road hazard',
                'description' => 'A fictional damaged sign for isolated offline integration tests.',
                'category' => 'Hazard',
                'incident_date' => '2026-11-15',
                'incident_time' => '12:30',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'upazila_or_location' => 'Fictional Block',
                'institution_id' => null,
                'institution_name' => 'Fictional Test Office',
                'identity_preference' => 'anonymous',
            ],
            'attachments' => $attachments,
        ];
    }

    private function metadata(UploadedFile $file): array
    {
        return [
            'id' => (string) Str::uuid(), 'name' => $file->getClientOriginalName(),
            'type' => $file->getMimeType(), 'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ];
    }

    private function sync(array $data)
    {
        return $this->actingAs($this->citizen)->postJson(route('reports.offline-api.sync'), $data);
    }

    private function upload(array $data, array $attachment, UploadedFile $file)
    {
        return $this->actingAs($this->citizen)->post(route('reports.offline-api.attachment', [
            'clientUuid' => $data['client_uuid'], 'attachmentId' => $attachment['id'],
        ]), ['owner' => $data['owner'], 'client_version' => $data['client_version'], 'file' => $file], ['Accept' => 'application/json']);
    }

    private function submit(array $data, array $extra = [])
    {
        return $this->actingAs($this->citizen)->postJson(route('reports.offline-api.submit', $data['client_uuid']), [
            'owner' => $data['owner'], 'client_version' => $data['client_version'], 'confirmed' => true,
            ...Arr::only($data, ['account_id', 'intended_email']), ...$extra,
        ]);
    }

    public function test_context_is_server_confirmed_private_and_preserves_the_old_contract(): void
    {
        $this->getJson(route('reports.offline-api.context'))->assertOk()
            ->assertJsonPath('owner', null)->assertJsonPath('role', 'guest')->assertJsonStructure(['csrf_token']);
        $this->actingAs($this->citizen)->getJson(route('reports.offline-api.context'))->assertOk()
            ->assertJsonPath('owner', (string) $this->citizen->id)->assertJsonPath('role', 'citizen');
        $this->getJson(route('reports.offline-context'))->assertExactJson(['owner' => (string) $this->citizen->id]);
        $this->actingAs(User::factory()->admin()->create())->getJson(route('reports.offline-api.context'))
            ->assertJsonPath('owner', null)->assertJsonPath('role', 'admin');
    }

    public function test_guests_and_administrators_cannot_transfer_citizen_drafts(): void
    {
        $data = $this->data();
        $this->postJson(route('reports.offline-api.sync'), $data)->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create())->postJson(route('reports.offline-api.sync'), $data)->assertForbidden();
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('offline_drafts', 0);
    }

    public function test_sync_creates_one_private_report_and_encrypted_fields_without_submitting(): void
    {
        $attachment = $this->metadata($this->fakePdf());
        $data = $this->data([$attachment]);
        $response = $this->sync($data)->assertCreated()->assertJsonPath('result', 'created')
            ->assertJsonPath('data.report_status', 'draft')->assertJsonPath('data.status', 'evidence_pending')
            ->assertJsonPath('data.sync_complete', false)->assertJsonPath('data.reference', null)
            ->assertJsonPath('data.attachments.0.uploaded', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $report = Report::query()->firstOrFail();
        $this->assertSame($this->citizen->id, $report->user_id);
        $this->assertSame($data['client_uuid'], $report->client_draft_uuid);
        $this->assertSame('12:30', $report->incident_time);
        $this->assertSame('Fictional Block', $report->upazila_or_location);
        $raw = DB::table('offline_drafts')->first();
        $this->assertStringNotContainsString($data['payload']['title'], $raw->payload);
        $this->assertStringNotContainsString($attachment['name'], $raw->sync_manifest);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $this->assertCount(0, $this->vaultFiles());
        $this->assertTrue(Schema::hasColumns('offline_drafts', ['report_id', 'sync_manifest', 'submission_receipt', 'report_fingerprint']));
        $this->assertNull($report->effectiveCaseStage());
    }

    public function test_repeated_sync_and_versioned_updates_are_idempotent(): void
    {
        $data = $this->data();
        $first = $this->sync($data)->assertCreated()->json('data');
        $this->sync($data)->assertOk()->assertJsonPath('result', 'unchanged')->assertJsonPath('data.report_uuid', $first['report_uuid']);
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('report_status_histories', 1);
        $data['client_version'] = 2;
        $data['expected_server_version'] = 1;
        $data['payload']['title'] = 'Updated fictional offline concern';
        $this->sync($data)->assertOk()->assertJsonPath('result', 'updated')->assertJsonPath('data.client_version', 2);
        $this->sync($data)->assertOk()->assertJsonPath('result', 'unchanged');
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('offline_drafts', 1);
        $this->assertDatabaseCount('report_status_histories', 2);
    }

    public function test_conflicts_preserve_server_and_local_input_without_overwriting(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        $changed = $data;
        $changed['payload']['title'] = 'A conflicting fictional title';
        $this->sync($changed)->assertConflict()->assertJsonPath('code', 'CONTENT_CONFLICT')
            ->assertJsonPath('data.payload.title', $data['payload']['title']);
        $changed['client_version'] = 3;
        $changed['expected_server_version'] = 2;
        $this->sync($changed)->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->assertSame($data['payload']['title'], Report::query()->firstOrFail()->title);
        $this->assertSame(1, OfflineDraft::query()->firstOrFail()->client_version);
    }

    public function test_expected_account_and_cross_account_ownership_are_enforced(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        $other = User::factory()->create();
        $url = route('reports.offline-api.show', $data['client_uuid']);
        $this->actingAs($other)->getJson($url.'?owner='.$other->id)->assertNotFound();
        $this->actingAs($other)->postJson(route('reports.offline-api.sync'), $data)->assertConflict()
            ->assertJsonPath('code', 'ACCOUNT_CHANGED')->assertJsonMissingPath('data');
        $data['owner'] = (string) $other->id;
        $this->postJson(route('reports.offline-api.sync'), $data)->assertConflict()
            ->assertJsonPath('code', 'REPORT_CONFLICT')->assertJsonMissingPath('data');
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_owner_can_recover_server_content_without_changing_revisions(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        $this->getJson(route('reports.offline-api.show', $data['client_uuid']).'?owner='.$data['owner'])
            ->assertOk()->assertJsonPath('data.payload.title', $data['payload']['title'])
            ->assertJsonPath('data.client_version', 1)->assertJsonPath('data.sync_complete', true);
        $this->assertDatabaseCount('report_status_histories', 1);
    }

    public function test_simplified_client_binds_durable_identity_for_drafts_and_queued_submission(): void
    {
        $data = [...$this->data(), 'intended_email' => $this->citizen->email, 'account_id' => $this->citizen->offlineAccountId()];
        $this->sync($data)->assertCreated()->assertJsonPath('data.report_status', 'draft');
        $wrong = [...$data, 'account_id' => (string) Str::uuid()];
        $this->sync($wrong)->assertConflict()->assertJsonPath('code', 'ACCOUNT_CHANGED')->assertJsonMissingPath('data');
        $this->submit($data, ['account_id' => $wrong['account_id']])->assertConflict()
            ->assertJsonPath('code', 'ACCOUNT_CHANGED')->assertJsonMissingPath('data');
        $this->assertSame(ReportStatus::Draft, Report::query()->firstOrFail()->status);
        // A legitimate email change retains the same durable ownership proof.
        $this->citizen->update(['email' => 'fictional-new-address@example.test']);
        $first = $this->submit($data, ['intended_email' => $this->citizen->email])->assertOk()
            ->assertJsonPath('data.report_status', 'submitted')->json('data.reference');
        $this->submit($data, ['intended_email' => $this->citizen->email])->assertOk()
            ->assertJsonPath('data.reference', $first);
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('public_case_summaries', 0);
    }

    public function test_session_revalidation_does_not_consume_the_submission_rate_limit(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->getJson(route('reports.offline-api.context'))->assertOk();
        }
        $this->submit($data)->assertOk()->assertJsonPath('data.report_status', 'submitted');
    }

    public function test_legacy_drafts_can_link_without_losing_payload_or_incrementing_revision(): void
    {
        $data = $this->data();
        $legacy = $this->citizen->offlineDrafts()->create([
            'client_uuid' => $data['client_uuid'], 'client_version' => 2, 'status' => 'synced',
            'payload' => ['title' => $data['payload']['title'], 'description' => $data['payload']['description'],
                'category' => 'Hazard', 'incident_date' => '2026-11-15',
                'location' => ['division' => 'Dhaka', 'district' => 'Dhaka', 'address' => 'Fictional Block']],
        ]);
        $data['payload'] = ['title' => $data['payload']['title'], 'description' => $data['payload']['description'],
            'category' => 'Hazard', 'incident_date' => '2026-11-15', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'upazila_or_location' => 'Fictional Block', 'identity_preference' => 'anonymous'];
        $data['client_version'] = 2;
        $data['expected_server_version'] = 2;
        $this->sync($data)->assertOk()->assertJsonPath('data.client_version', 2)->assertJsonPath('data.report_status', 'draft');
        $this->assertNotNull($legacy->fresh()->report_id);
        $this->assertDatabaseCount('offline_drafts', 1);
        $this->assertDatabaseCount('reports', 1);
    }

    public function test_managed_records_cannot_bypass_coordinator_via_legacy_mutations(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        Sanctum::actingAs($this->citizen);
        $legacy = ['client_uuid' => $data['client_uuid'], 'client_version' => 2, 'payload' => ['title' => 'Bypass attempt']];
        $this->postJson('/api/v1/offline-drafts/sync', $legacy)->assertConflict();
        $this->patchJson('/api/v1/offline-drafts/'.$data['client_uuid'], Arr::except($legacy, ['client_uuid']))->assertConflict();
        $this->deleteJson('/api/v1/offline-drafts/'.$data['client_uuid'])->assertConflict();
        $this->assertSame($data['payload']['title'], OfflineDraft::query()->firstOrFail()->payload['title']);
        $this->assertDatabaseCount('offline_drafts', 1);
    }

    public function test_existing_soft_deleted_or_modified_report_identifiers_are_not_reused(): void
    {
        $data = $this->data();
        $existing = Report::factory()->draft()->create(['user_id' => $this->citizen->id, 'client_draft_uuid' => $data['client_uuid']]);
        $existing->delete();
        $this->sync($data)->assertConflict()->assertJsonPath('code', 'REPORT_CONFLICT');
        $this->assertDatabaseCount('offline_drafts', 0);
        $this->assertSame(1, Report::withTrashed()->count());
    }

    public function test_external_report_edits_are_detected_before_sync_or_submission(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        Report::query()->firstOrFail()->forceFill(['title' => 'Newer online draft change'])->save();
        $this->sync($data)->assertConflict()->assertJsonPath('code', 'REPORT_CONFLICT');
        $this->submit($data)->assertConflict()->assertJsonPath('code', 'REPORT_CONFLICT');
        $this->assertSame('Newer online draft change', Report::query()->firstOrFail()->title);
    }

    public function test_real_pdf_and_image_uploads_are_encrypted_and_replay_without_duplicates(): void
    {
        $pdf = $this->fakePdf();
        $image = $this->fakeImage();
        $pdfMeta = $this->metadata($pdf);
        $imageMeta = $this->metadata($image);
        $data = $this->data([$pdfMeta, $imageMeta]);
        $this->sync($data)->assertCreated();
        $this->upload($data, $pdfMeta, $pdf)->assertCreated()->assertJsonPath('result', 'uploaded');
        $this->upload($data, $pdfMeta, $pdf)->assertOk()->assertJsonPath('result', 'unchanged');
        $this->upload($data, $imageMeta, $image)->assertCreated()->assertJsonPath('data.sync_complete', true);
        $this->assertDatabaseCount('evidence_items', 2);
        $this->assertDatabaseCount('evidence_access_logs', 2);
        foreach (EvidenceItem::query()->get() as $item) {
            $this->assertTrue($this->vault()->verifyIntegrity($item)['ok']);
            $this->assertNotSame(file_get_contents($item->mime_type === 'application/pdf' ? $pdf->getRealPath() : $image->getRealPath()), file_get_contents($this->cipherPath($item)));
        }
        $raw = DB::table('offline_drafts')->first();
        $this->assertStringNotContainsString($pdfMeta['name'], $raw->sync_manifest);
        $this->assertSame(1, OfflineDraft::query()->firstOrFail()->client_version);
    }

    public function test_partial_uploads_are_recoverable_and_block_final_submission(): void
    {
        $first = $this->fakePdf('first.pdf');
        $second = $this->fakePdf('second.pdf');
        $firstMeta = $this->metadata($first);
        $secondMeta = $this->metadata($second);
        $data = $this->data([$firstMeta, $secondMeta]);
        $this->sync($data)->assertCreated();
        $this->upload($data, $firstMeta, $first)->assertCreated()->assertJsonPath('data.sync_complete', false);
        $this->submit($data)->assertConflict()->assertJsonPath('code', 'EVIDENCE_PENDING');
        $this->assertSame(ReportStatus::Draft, Report::query()->firstOrFail()->status);
        $this->getJson(route('reports.offline-api.show', $data['client_uuid']).'?owner='.$data['owner'])
            ->assertOk()->assertJsonCount(2, 'data.attachments');
        $this->upload($data, $secondMeta, $second)->assertCreated()->assertJsonPath('data.sync_complete', true);
        $this->submit($data)->assertOk()->assertJsonPath('result', 'submitted');
        $this->assertDatabaseCount('evidence_items', 2);
    }

    public function test_attachment_bytes_type_hash_and_idempotency_scope_are_verified(): void
    {
        $file = $this->fakePdf();
        $metadata = $this->metadata($file);
        $data = $this->data([$metadata]);
        $this->sync($data)->assertCreated();
        $this->upload($data, $metadata, $this->fakeImage())->assertUnprocessable();
        $this->upload($data, $metadata, $file)->assertCreated();
        $other = $this->data([$metadata]);
        $this->sync($other)->assertCreated();
        $this->upload($other, $metadata, $file)->assertConflict()->assertJsonPath('code', 'ATTACHMENT_CONFLICT');
        $this->assertDatabaseCount('evidence_items', 1);
    }

    public function test_changed_file_set_after_upload_conflicts_but_text_updates_keep_receipts(): void
    {
        $file = $this->fakePdf();
        $metadata = $this->metadata($file);
        $data = $this->data([$metadata]);
        $this->sync($data)->assertCreated();
        $this->upload($data, $metadata, $file)->assertCreated();
        $changed = $data;
        $changed['client_version'] = 2;
        $changed['expected_server_version'] = 1;
        $changed['attachments'] = [];
        $this->sync($changed)->assertConflict()->assertJsonPath('code', 'ATTACHMENTS_FROZEN');
        $changed['attachments'] = [$metadata];
        $changed['payload']['title'] = 'A text-only fictional update';
        $this->sync($changed)->assertOk()->assertJsonPath('data.attachments.0.uploaded', true)->assertJsonPath('data.client_version', 2);
        $this->submit($data)->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->submit($changed)->assertOk()->assertJsonPath('data.report_status', 'submitted');
    }

    public function test_explicit_final_submission_returns_a_stable_encrypted_receipt_and_never_publishes(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        $this->submit($data, ['confirmed' => false])->assertUnprocessable();
        $first = $this->submit($data)->assertOk()->assertJsonPath('result', 'submitted')->assertJsonPath('data.report_status', 'submitted')->json('data');
        $this->assertNotNull($first['reference']);
        $report = Report::query()->firstOrFail();
        $this->assertSame(CaseStage::Received, $report->case_stage);
        $this->assertSame(0, $report->case_stage_version);
        $this->submit($data)->assertOk()->assertJsonPath('result', 'unchanged')->assertJsonPath('data.reference', $first['reference']);
        $this->sync($data)->assertOk()->assertJsonPath('result', 'submitted')->assertJsonPath('data.report_uuid', $first['report_uuid']);
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('report_status_histories', 2);
        $this->assertDatabaseCount('public_case_summaries', 0);
        $raw = DB::table('offline_drafts')->value('submission_receipt');
        $this->assertStringNotContainsString($first['reference'], $raw);
        $data['client_version'] = 2;
        $data['expected_server_version'] = 1;
        $this->sync($data)->assertConflict()->assertJsonPath('code', 'ALREADY_SUBMITTED');
    }

    public function test_final_submission_reuses_existing_report_validation(): void
    {
        $data = $this->data();
        $data['payload']['description'] = 'short';
        $this->sync($data)->assertCreated();
        $this->submit($data)->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->assertSame(ReportStatus::Draft, Report::query()->firstOrFail()->status);
        $this->assertNull(OfflineDraft::query()->firstOrFail()->submitted_at);
    }

    public function test_missing_or_tampered_evidence_cannot_be_finalized(): void
    {
        $file = $this->fakePdf();
        $metadata = $this->metadata($file);
        $data = $this->data([$metadata]);
        $this->sync($data)->assertCreated();
        $this->upload($data, $metadata, $file)->assertCreated();
        file_put_contents($this->cipherPath(EvidenceItem::query()->firstOrFail()), 'tampered synthetic test bytes');
        $this->submit($data)->assertConflict()->assertJsonPath('code', 'EVIDENCE_PENDING');
        $this->assertSame(ReportStatus::Draft, Report::query()->firstOrFail()->status);
    }

    public function test_failed_receipt_persistence_rolls_back_report_submission(): void
    {
        $data = $this->data();
        $this->sync($data)->assertCreated();
        OfflineDraft::saving(function (OfflineDraft $draft): void {
            if ($draft->submitted_at !== null) {
                throw new RuntimeException('Simulated receipt persistence failure.');
            }
        });
        try {
            $this->submit($data)->assertStatus(500)->assertJsonPath('code', 'SERVER_ERROR');
        } finally {
            OfflineDraft::flushEventListeners();
        }
        $report = Report::query()->firstOrFail();
        $this->assertSame(ReportStatus::Draft, $report->status);
        $this->assertNull($report->reference);
        $this->assertNull($report->submitted_at);
        $this->assertDatabaseCount('report_status_histories', 1);
        $this->assertNull(OfflineDraft::query()->firstOrFail()->submitted_at);
    }

    public function test_upload_receipt_failure_removes_only_new_rolled_back_ciphertext(): void
    {
        $file = $this->fakePdf();
        $metadata = $this->metadata($file);
        $data = $this->data([$metadata]);
        $this->sync($data)->assertCreated();
        OfflineDraft::saving(function (OfflineDraft $draft): void {
            if (collect($draft->sync_manifest)->contains(fn ($item) => ! empty($item['evidence_uuid']))) {
                throw new RuntimeException('Simulated upload receipt failure.');
            }
        });
        try {
            $this->upload($data, $metadata, $file)->assertStatus(500)->assertJsonPath('code', 'SERVER_ERROR');
        } finally {
            OfflineDraft::flushEventListeners();
        }
        $this->assertDatabaseCount('evidence_items', 0);
        $this->assertDatabaseCount('evidence_access_logs', 0);
        $this->assertCount(0, $this->vaultFiles());
        $this->assertNull(OfflineDraft::query()->firstOrFail()->sync_manifest[0]['evidence_uuid']);
        $this->upload($data, $metadata, $file)->assertCreated();
    }

    public function test_failed_sync_does_not_leave_a_report_or_history(): void
    {
        OfflineDraft::creating(function (): void {
            throw new RuntimeException('Simulated offline persistence failure.');
        });
        try {
            $this->sync($this->data())->assertStatus(500)->assertJsonPath('code', 'SERVER_ERROR');
        } finally {
            OfflineDraft::flushEventListeners();
        }
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('report_status_histories', 0);
        $this->assertDatabaseCount('offline_drafts', 0);
    }

    public static function invalidSyncInputs(): array
    {
        return [
            'invalid uuid' => ['client_uuid', 'not-a-uuid'],
            'invalid revision' => ['client_version', 0],
            'overflow revision' => ['client_version', 4294967296],
            'missing consent' => ['sync_authorized', false],
            'unknown privileged field' => ['payload.status', 'verified'],
            'invalid category' => ['payload.category', 'Made Up'],
            'wrong district' => ['payload.district', 'Sylhet'],
            'array title' => ['payload.title', ['unexpected']],
            'long title' => ['payload.title', str_repeat('x', 201)],
            'invalid owner' => ['owner', '../4'],
            'empty anonymous draft' => ['payload', ['identity_preference' => 'anonymous']],
            'invalid evidence type' => ['attachments', [['id' => 'bd0200d6-1514-47e1-a47f-a128ab2fd548', 'name' => 'active.svg', 'type' => 'image/svg+xml', 'size' => 100, 'sha256' => str_repeat('a', 64)]]],
        ];
    }

    #[DataProvider('invalidSyncInputs')]
    public function test_invalid_inputs_never_create_server_records(string $field, mixed $value): void
    {
        $data = $this->data();
        data_set($data, $field, $value);
        $this->sync($data)->assertUnprocessable();
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('offline_drafts', 0);
    }

    public function test_localization_and_explicitly_enabled_csrf_are_enforced(): void
    {
        $data = $this->data();
        $this->actingAs($this->citizen)->withSession(['locale' => 'bn']);
        $this->postJson(route('reports.offline-api.sync'), [...$data, 'sync_authorized' => false])
            ->assertUnprocessable()->assertJsonPath('message', __('offline.errors.INVALID_DATA', [], 'bn'));
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->withSession(['_token' => 'synthetic-csrf-token']);
        $this->postJson(route('reports.offline-api.sync'), $data)->assertStatus(419);
        $this->assertDatabaseCount('reports', 0);
        $this->postJson(route('reports.offline-api.sync'), $data, ['X-CSRF-TOKEN' => 'synthetic-csrf-token'])->assertCreated();
    }
}
