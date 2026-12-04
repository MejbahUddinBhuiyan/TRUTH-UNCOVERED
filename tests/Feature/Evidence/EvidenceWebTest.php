<?php

namespace Tests\Feature\Evidence;

use App\Enums\EvidenceAccessAction;
use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class EvidenceWebTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvidenceVault();
    }

    private function draftReport(?User $owner = null): Report
    {
        return Report::factory()->draft()->create(['user_id' => ($owner ?? User::factory()->create())->id]);
    }

    private function upload(Report $report, $file, array $extra = [])
    {
        return $this->actingAs($report->user)->post(
            route('evidence.store', $report),
            array_merge(['file' => $file, 'idempotency_key' => (string) Str::uuid()], $extra)
        );
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $report = $this->draftReport();

        $this->get(route('evidence.index', $report))->assertRedirect(route('login'));
        $this->post(route('evidence.store', $report))->assertRedirect(route('login'));
    }

    public function test_owner_sees_vault_page_in_english_and_bangla(): void
    {
        $report = $this->draftReport();

        $this->actingAs($report->user)
            ->get(route('evidence.index', $report))
            ->assertOk()
            ->assertSee('Evidence for this report')
            ->assertSee('Encrypt and upload');

        $this->withSession(['locale' => 'bn'])
            ->get(route('evidence.index', $report))
            ->assertOk()
            ->assertSee('এই প্রতিবেদনের প্রমাণ')
            ->assertSee('এনক্রিপ্ট করে আপলোড করুন');
    }

    public function test_report_details_page_links_to_the_vault(): void
    {
        $report = $this->draftReport();

        $this->actingAs($report->user)
            ->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee(route('evidence.index', $report), false)
            ->assertSee('Open Evidence Vault');
    }

    public function test_uploaded_image_is_encrypted_at_rest_with_a_watermarked_copy(): void
    {
        $report = $this->draftReport();
        $file = $this->fakeImage('road.jpg');
        $original = file_get_contents($file->getRealPath());

        $this->upload($report, $file)
            ->assertRedirect(route('evidence.index', $report))
            ->assertSessionHas('status', 'Evidence encrypted and saved.');

        $item = EvidenceItem::sole();
        $cipher = file_get_contents($this->cipherPath($item));

        $this->assertSame('image', $item->kind->value);
        $this->assertSame('image/jpeg', $item->mime_type);
        $this->assertSame(hash('sha256', $original), $item->sha256);
        $this->assertStringStartsWith('TUEV', $cipher);
        $this->assertStringNotContainsString(substr($original, 0, 64), $cipher);
        $this->assertStringNotContainsString("\xFF\xD8\xFF", substr($cipher, 0, 64));

        $this->assertTrue($item->hasWatermarkCopy());
        $this->assertFileExists($this->cipherPath($item, true));
        $this->assertCount(2, $this->vaultFiles());

        $this->assertDatabaseHas('evidence_access_logs', [
            'evidence_item_id' => $item->id,
            'action' => EvidenceAccessAction::Uploaded->value,
        ]);
    }

    public function test_preview_serves_watermarked_copy_and_download_serves_exact_original(): void
    {
        $report = $this->draftReport();
        $file = $this->fakeImage();
        $original = file_get_contents($file->getRealPath());
        $this->upload($report, $file);
        $item = EvidenceItem::sole();

        $preview = $this->actingAs($report->user)->get(route('evidence.preview', $item));
        $preview->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $copy = $preview->streamedContent();
        $this->assertNotSame($original, $copy);
        $this->assertNotFalse(imagecreatefromstring($copy));

        $download = $this->actingAs($report->user)->get(route('evidence.download', $item));
        $download->assertOk()->assertDownload($item->downloadName());
        $this->assertSame($original, $download->streamedContent());

        $this->actingAs($report->user)
            ->get(route('evidence.show', $item))
            ->assertOk()
            ->assertSee($report->user->email)
            ->assertSee('Chain of custody');
    }

    public function test_other_users_cannot_see_or_open_evidence(): void
    {
        $report = $this->draftReport();
        $this->upload($report, $this->fakeImage());
        $item = EvidenceItem::sole();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('evidence.index', $report))->assertNotFound();
        $this->actingAs($stranger)->get(route('evidence.show', $item))->assertNotFound();
        $this->actingAs($stranger)->get(route('evidence.preview', $item))->assertNotFound();
        $this->actingAs($stranger)->get(route('evidence.download', $item))->assertNotFound();
        $this->actingAs($stranger)->delete(route('evidence.destroy', $item))->assertNotFound();
        $this->actingAs($stranger)
            ->post(route('evidence.store', $report), ['file' => $this->fakeImage()])
            ->assertNotFound();

        $this->assertSame(1, EvidenceItem::count());
    }

    public function test_admin_reviewer_can_view_but_not_upload(): void
    {
        $report = $this->draftReport();
        $this->upload($report, $this->fakePdf());
        $item = EvidenceItem::sole();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->get(route('evidence.index', $report))->assertOk();
        $this->actingAs($admin)->get(route('evidence.download', $item))->assertOk();
        $this->actingAs($admin)
            ->post(route('evidence.store', $report), ['file' => $this->fakePdf()])
            ->assertNotFound();
    }

    public function test_disguised_and_mismatched_files_are_rejected_without_writing_anything(): void
    {
        $report = $this->draftReport();

        $this->from(route('evidence.index', $report))
            ->upload($report, $this->fakeDisguisedScript())
            ->assertRedirect(route('evidence.index', $report))
            ->assertSessionHasErrors('file');

        $this->from(route('evidence.index', $report))
            ->upload($report, $this->fakePdf('photo.jpg'))
            ->assertSessionHasErrors('file');

        $this->assertSame(0, EvidenceItem::count());
        $this->assertCount(0, $this->vaultFiles());
    }

    public function test_repeated_form_submission_does_not_create_duplicates(): void
    {
        $report = $this->draftReport();
        $key = (string) Str::uuid();

        $this->upload($report, $this->fakePdf(), ['idempotency_key' => $key]);
        $this->upload($report, $this->fakePdf(), ['idempotency_key' => $key])
            ->assertSessionHas('status', 'This upload was already received. No duplicate was created.');

        $this->assertSame(1, EvidenceItem::count());
        $this->assertCount(1, $this->vaultFiles());
    }

    public function test_owner_can_delete_while_draft_but_not_after_submission(): void
    {
        $report = $this->draftReport();
        $this->upload($report, $this->fakePdf());
        $this->upload($report, $this->fakePdf('second.pdf'));
        [$first, $second] = EvidenceItem::orderBy('id')->get()->all();

        $this->actingAs($report->user)
            ->delete(route('evidence.destroy', $first))
            ->assertRedirect(route('evidence.index', $report));

        $this->assertSoftDeleted($first);
        $this->assertSame($report->user_id, $first->fresh()->deleted_by ?? EvidenceItem::withTrashed()->find($first->id)->deleted_by);

        $report->forceFill(['status' => ReportStatus::Submitted])->save();

        $this->actingAs($report->user)
            ->delete(route('evidence.destroy', $second))
            ->assertForbidden();

        $this->assertNotSoftDeleted($second);
    }

    public function test_closed_reports_do_not_accept_new_evidence(): void
    {
        $report = $this->draftReport();
        $report->forceFill(['status' => ReportStatus::Rejected])->save();

        $this->upload($report, $this->fakePdf())->assertForbidden();

        $this->actingAs($report->user)
            ->get(route('evidence.index', $report))
            ->assertOk()
            ->assertSee('Evidence can no longer be added because this report is closed.');
    }

    public function test_submitted_reports_still_accept_new_evidence(): void
    {
        $report = $this->draftReport();
        $report->forceFill(['status' => ReportStatus::Submitted])->save();

        $this->upload($report, $this->fakePdf())->assertRedirect(route('evidence.index', $report));

        $this->assertSame(1, EvidenceItem::count());
    }

    public function test_tampered_ciphertext_fails_closed(): void
    {
        $report = $this->draftReport();
        $this->upload($report, $this->fakePdf());
        $item = EvidenceItem::sole();

        $path = $this->cipherPath($item);
        $bytes = file_get_contents($path);
        $bytes[60] = chr(ord($bytes[60]) ^ 1);
        file_put_contents($path, $bytes);

        $this->actingAs($report->user)->get(route('evidence.download', $item))->assertStatus(409);
        $this->actingAs($report->user)->get(route('evidence.preview', $item))->assertStatus(409);
    }

    public function test_missing_ciphertext_returns_gone(): void
    {
        $report = $this->draftReport();
        $this->upload($report, $this->fakePdf());
        $item = EvidenceItem::sole();
        unlink($this->cipherPath($item));

        $this->actingAs($report->user)->get(route('evidence.download', $item))->assertStatus(410);
    }

    public function test_per_report_limit_is_enforced(): void
    {
        config(['evidence.max_items_per_report' => 1]);
        $report = $this->draftReport();

        $this->upload($report, $this->fakePdf());
        $this->from(route('evidence.index', $report))
            ->upload($report, $this->fakePdf('two.pdf'))
            ->assertSessionHasErrors('file');

        $this->assertSame(1, EvidenceItem::count());
    }

    public function test_non_uuid_route_parameters_are_not_matched(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/evidence/1')->assertNotFound();
        $this->actingAs($user)->get('/reports/1/evidence')->assertNotFound();
    }
}
