<?php

namespace Tests\Feature\Admin;

use App\Enums\EvidenceAccessAction;
use App\Enums\EvidenceKind;
use App\Models\EvidenceAccessLog;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class EvidenceReviewTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvidenceVault();
    }

    private function reportWithEvidence(array $attributes = [], array $evidence = []): Report
    {
        $report = Report::factory()->submitted()->create($attributes);
        EvidenceItem::factory()->forReport($report)->create($evidence);

        return $report;
    }

    public function test_guests_and_citizens_cannot_access_evidence_review(): void
    {
        $report = $this->reportWithEvidence();
        $urls = [route('admin.evidence.index'), route('admin.evidence.show', $report)];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        $this->actingAs($report->user);
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_routes_require_authentication_administrator_and_uuid_report_binding(): void
    {
        foreach (['admin.evidence.index', 'admin.evidence.show'] as $name) {
            $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertContains('auth', $middleware);
            $this->assertContains('admin', $middleware);
        }

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/evidence/1')->assertNotFound();
    }

    public function test_queue_excludes_drafts_empty_reports_and_soft_deleted_evidence_and_reports(): void
    {
        $visible = $this->reportWithEvidence(['title' => 'Visible submitted evidence']);
        $draft = Report::factory()->draft()->create(['title' => 'Private draft evidence']);
        EvidenceItem::factory()->forReport($draft)->create();
        Report::factory()->submitted()->create(['title' => 'No evidence report']);
        $removedEvidence = $this->reportWithEvidence(['title' => 'Removed evidence report']);
        $removedEvidence->evidenceItems()->first()->delete();
        $removedReport = $this->reportWithEvidence(['title' => 'Removed report']);
        $removedReport->delete();

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.evidence.index'))
            ->assertOk()
            ->assertSee($visible->title)
            ->assertDontSee($draft->title)
            ->assertDontSee('No evidence report')
            ->assertDontSee('Removed evidence report')
            ->assertDontSee('Removed report');

        $this->assertSame(1, $response->viewData('reports')->total());
        $this->get(route('admin.evidence.show', $draft))->assertNotFound();
        $this->get(route('admin.evidence.show', $removedReport))->assertNotFound();
    }

    public function test_queue_search_status_and_kind_filters_work_together(): void
    {
        $target = $this->reportWithEvidence([
            'title' => 'Fictional Bridge Notice',
            'status' => 'under_review',
            'reference' => 'TU-EVIDENCE-TARGET',
        ], ['kind' => EvidenceKind::Document]);
        $wrongStatus = $this->reportWithEvidence(['title' => 'Fictional Bridge Submitted'], ['kind' => EvidenceKind::Document]);
        $wrongKind = $this->reportWithEvidence(['title' => 'Fictional Bridge Photo', 'status' => 'under_review']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.evidence.index', ['search' => 'Bridge', 'status' => 'under_review', 'kind' => 'document']))
            ->assertOk()->assertSee($target->title)
            ->assertDontSee($wrongStatus->title)->assertDontSee($wrongKind->title);

        $this->get(route('admin.evidence.index', ['search' => 'TU-EVIDENCE-TARGET']))
            ->assertOk()->assertSee($target->title)->assertDontSee($wrongStatus->title);
    }

    public function test_queue_lists_all_types_count_and_latest_upload_in_date_order(): void
    {
        $this->freezeTime();
        $older = $this->reportWithEvidence(['title' => 'Older Evidence Report'], ['created_at' => now()->subDays(5)]);
        $newer = $this->reportWithEvidence(['title' => 'Newer Evidence Report'], ['created_at' => now()->subDay()]);
        EvidenceItem::factory()->forReport($newer)->create(['kind' => EvidenceKind::Video, 'created_at' => now()]);

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.evidence.index'))->assertOk()
            ->assertSeeInOrder([$newer->title, $older->title])
            ->assertSee(EvidenceKind::Image->label())->assertSee(EvidenceKind::Video->label());

        $first = $response->viewData('reports')->first();
        $this->assertSame($newer->id, $first->id);
        $this->assertSame(2, $first->evidence_items_count);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $first->latest_evidence_at);
        $this->assertSame(['image', 'video'], $first->evidenceItems->pluck('kind')->map(fn ($kind) => $kind->value)->sort()->values()->all());
    }

    public function test_pagination_keeps_filters_and_counts_reports_instead_of_items(): void
    {
        for ($index = 0; $index < 17; $index++) {
            $this->reportWithEvidence(['title' => 'Fictional queue '.$index]);
        }

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.evidence.index', ['search' => 'Fictional', 'status' => 'submitted', 'kind' => 'image']))
            ->assertOk();

        $reports = $response->viewData('reports');
        $this->assertSame(17, $reports->total());
        $this->assertCount(15, $reports);
        foreach (['search=Fictional', 'status=submitted', 'kind=image'] as $parameter) {
            $this->assertStringContainsString($parameter, $reports->url(2));
        }
        $this->get($reports->url(2))->assertOk();
    }

    public function test_filters_are_validated_and_errors_are_localized(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->withSession(['locale' => 'bn'])
            ->from(route('admin.evidence.index'))
            ->get(route('admin.evidence.index', ['search' => str_repeat('x', 151), 'status' => 'draft', 'kind' => 'script', 'page' => 0]))
            ->assertRedirect(route('admin.evidence.index'))
            ->assertSessionHasErrors([
                'search' => __('admin.evidence.invalid_search'),
                'status' => __('admin.evidence.invalid_status'),
                'kind' => __('admin.evidence.invalid_kind'),
                'page' => __('admin.evidence.invalid_page'),
            ]);

        $this->get(route('admin.evidence.index', ['search' => ['unexpected'], 'status' => ['submitted'], 'kind' => ['image']]))
            ->assertSessionHasErrors(['search', 'status', 'kind']);
    }

    public function test_pages_and_empty_states_render_in_english_and_bangla(): void
    {
        $report = Report::factory()->submitted()->create();
        $this->actingAs(User::factory()->admin()->create());

        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['locale' => $locale])->get(route('admin.evidence.index'))
                ->assertOk()->assertSee(__('admin.evidence.empty_title', [], $locale));
            $this->get(route('admin.evidence.show', $report))
                ->assertOk()->assertSee(__('admin.evidence.no_items', [], $locale));
            $item = EvidenceItem::factory()->forReport($report)->create();
            $this->get(route('admin.evidence.index'))->assertOk()->assertSee(__('admin.evidence.title', [], $locale));
            $this->get(route('admin.evidence.show', $report))
                ->assertOk()->assertSee(__('admin.evidence.preview_custody', [], $locale));
            $item->delete();
        }

        $this->assertSame(
            array_keys(Arr::dot(require lang_path('en/admin.php'))),
            array_keys(Arr::dot(require lang_path('bn/admin.php'))),
        );
    }

    public function test_detail_escapes_metadata_links_to_authorized_vault_and_leaks_no_keys_or_identity(): void
    {
        $report = $this->reportWithEvidence(['description' => 'PRIVATE-REPORT-DESCRIPTION'], [
            'original_name' => '<script>alert("name")</script>.jpg',
            'description' => '<img src=x onerror=alert("description")>',
        ]);
        $item = $report->evidenceItems()->first();
        $before = $item->getAttributes();

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.evidence.show', $report))
            ->assertOk()
            ->assertSee($item->original_name)
            ->assertSee($item->description)
            ->assertDontSee($item->original_name, false)
            ->assertDontSee($item->description, false)
            ->assertSee(route('evidence.index', $report), false)
            ->assertSee(route('evidence.show', $item), false)
            ->assertSee(route('admin.reports.show', $report), false)
            ->assertDontSee($report->user->email)
            ->assertDontSee('PRIVATE-REPORT-DESCRIPTION');

        foreach (['storage_key', 'wrapped_key'] as $field) {
            $response->assertDontSee($item->$field, false);
        }
        $this->assertSame($before, $item->fresh()->getAttributes());
        $this->assertSame(0, EvidenceAccessLog::count());

        $queue = $this->get(route('admin.evidence.index'))->assertOk()
            ->assertSee(route('admin.evidence.show', $report), false);
        $queue->assertDontSee($item->storage_key, false)->assertDontSee($item->wrapped_key, false);
    }

    public function test_real_secure_preview_and_download_record_custody_without_changing_original(): void
    {
        $report = Report::factory()->submitted()->create();
        $file = $this->fakePdf();
        $original = file_get_contents($file->getRealPath());
        $item = $this->vault()->store($report, $report->user, $file, null, null, 'web');
        $item->refresh();
        $beforeCipherHash = hash_file('sha256', $this->cipherPath($item));
        $beforeAttributes = $item->getAttributes();
        $administrator = User::factory()->admin()->create();

        $this->actingAs($administrator)->get(route('admin.evidence.show', $report))
            ->assertOk()->assertSee(route('evidence.show', $item), false);
        $this->get(route('evidence.show', $item))->assertOk()
            ->assertSee(route('evidence.preview', $item), false)
            ->assertSee(route('evidence.download', $item), false);
        $preview = $this->get(route('evidence.preview', $item))->assertOk();
        $this->assertSame($original, $preview->streamedContent());
        $download = $this->get(route('evidence.download', $item))->assertOk()->assertDownload($item->downloadName());
        $this->assertSame($original, $download->streamedContent());

        foreach ([EvidenceAccessAction::Previewed, EvidenceAccessAction::Downloaded] as $action) {
            $this->assertDatabaseHas('evidence_access_logs', [
                'evidence_item_id' => $item->id,
                'user_id' => $administrator->id,
                'action' => $action->value,
                'channel' => 'web',
            ]);
        }
        $this->assertSame(3, EvidenceAccessLog::count());
        $this->assertSame($beforeAttributes, $item->fresh()->getAttributes());
        $this->assertSame($beforeCipherHash, hash_file('sha256', $this->cipherPath($item)));
    }
}
