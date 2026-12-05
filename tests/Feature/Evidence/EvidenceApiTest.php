<?php

namespace Tests\Feature\Evidence;

use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class EvidenceApiTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvidenceVault();
    }

    private function ownedDraft(): Report
    {
        $report = Report::factory()->draft()->create();
        Sanctum::actingAs($report->user);

        return $report;
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $report = Report::factory()->draft()->create();
        $uuid = (string) Str::uuid();

        $this->getJson("/api/v1/reports/{$report->uuid}/evidence")->assertUnauthorized();
        $this->postJson("/api/v1/reports/{$report->uuid}/evidence")->assertUnauthorized();
        $this->getJson("/api/v1/evidence/{$uuid}")->assertUnauthorized();
        $this->getJson("/api/v1/evidence/{$uuid}/download")->assertUnauthorized();
        $this->deleteJson("/api/v1/evidence/{$uuid}")->assertUnauthorized();
    }

    public function test_upload_returns_201_without_internal_fields(): void
    {
        $report = $this->ownedDraft();

        $response = $this->post("/api/v1/reports/{$report->uuid}/evidence", [
            'file' => $this->fakePdf(),
            'description' => 'Fictional notice',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.kind', 'document')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.report_uuid', $report->uuid)
            ->assertJsonPath('data.description', 'Fictional notice')
            ->assertJsonMissingPath('data.id')
            ->assertJsonMissingPath('data.storage_key')
            ->assertJsonMissingPath('data.wrapped_key');

        $body = $response->getContent();
        $item = EvidenceItem::sole();
        $this->assertStringNotContainsString($item->storage_key, $body);
        $this->assertStringNotContainsString($item->wrapped_key, $body);
    }

    public function test_idempotency_key_header_makes_retries_safe(): void
    {
        $report = $this->ownedDraft();
        $headers = ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()];

        $first = $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $this->fakePdf()], $headers)
            ->assertCreated();
        $second = $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $this->fakePdf()], $headers)
            ->assertOk();

        $this->assertSame($first->json('data.uuid'), $second->json('data.uuid'));
        $this->assertSame(1, EvidenceItem::count());
    }

    public function test_video_upload_and_preview_stream(): void
    {
        $report = $this->ownedDraft();
        $video = $this->fakeVideo();
        $original = file_get_contents($video->getRealPath());

        $uuid = $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $video], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'video')
            ->assertJsonPath('data.has_watermark_copy', false)
            ->json('data.uuid');

        $preview = $this->get("/api/v1/evidence/{$uuid}/preview")
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4');

        $this->assertSame($original, $preview->streamedContent());
    }

    public function test_list_show_and_download(): void
    {
        $report = $this->ownedDraft();
        $pdf = $this->fakePdf();
        $original = file_get_contents($pdf->getRealPath());
        $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $pdf], ['Accept' => 'application/json']);
        $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $this->fakeImage()], ['Accept' => 'application/json']);

        $this->getJson("/api/v1/reports/{$report->uuid}/evidence")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $item = EvidenceItem::where('kind', 'document')->sole();

        $this->getJson("/api/v1/evidence/{$item->uuid}")
            ->assertOk()
            ->assertJsonPath('data.sha256', hash('sha256', $original));

        $download = $this->get("/api/v1/evidence/{$item->uuid}/download")->assertOk();
        $this->assertSame($original, $download->streamedContent());
    }

    public function test_invalid_files_return_422(): void
    {
        $report = $this->ownedDraft();

        $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $this->fakeDisguisedScript()], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->postJson("/api/v1/reports/{$report->uuid}/evidence", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->post("/api/v1/reports/{$report->uuid}/evidence", [
            'file' => $this->fakePdf(),
            'idempotency_key' => 'not-a-uuid',
        ], ['Accept' => 'application/json'])->assertJsonValidationErrors('idempotency_key');
    }

    public function test_other_users_get_404(): void
    {
        $report = $this->ownedDraft();
        $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $this->fakePdf()], ['Accept' => 'application/json']);
        $item = EvidenceItem::sole();

        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/reports/{$report->uuid}/evidence")->assertNotFound();
        $this->getJson("/api/v1/evidence/{$item->uuid}")->assertNotFound();
        $this->getJson("/api/v1/evidence/{$item->uuid}/download")->assertNotFound();
        $this->deleteJson("/api/v1/evidence/{$item->uuid}")->assertNotFound();
    }

    public function test_delete_is_locked_after_submission(): void
    {
        $report = $this->ownedDraft();
        $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $this->fakePdf()], ['Accept' => 'application/json']);
        $item = EvidenceItem::sole();

        $report->forceFill(['status' => ReportStatus::Submitted])->save();
        $this->deleteJson("/api/v1/evidence/{$item->uuid}")->assertForbidden();

        $report->forceFill(['status' => ReportStatus::Draft])->save();
        $this->deleteJson("/api/v1/evidence/{$item->uuid}")->assertOk();
        $this->assertSoftDeleted($item);
    }

    public function test_missing_master_key_returns_503_and_stores_nothing(): void
    {
        config(['evidence.master_key' => null]);
        $report = $this->ownedDraft();

        $this->post("/api/v1/reports/{$report->uuid}/evidence", ['file' => $this->fakePdf()], ['Accept' => 'application/json'])
            ->assertStatus(503);

        $this->assertSame(0, EvidenceItem::count());
        $this->assertCount(0, $this->vaultFiles());
    }
}
