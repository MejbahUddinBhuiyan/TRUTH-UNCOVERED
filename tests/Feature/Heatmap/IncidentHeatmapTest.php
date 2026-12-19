<?php

namespace Tests\Feature\Heatmap;

use App\Enums\ReportStatus;
use App\Models\EvidenceItem;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IncidentHeatmapTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/public/heatmap/incidents';

    private function createPublicSummaries(int $count, array $overrides = []): void
    {
        for ($i = 0; $i < $count; $i++) {
            PublicCaseSummary::create([
                'reference' => 'TU-MAP-'.Str::upper(Str::random(10)),
                'title' => 'Private narrative excluded from heatmap',
                'summary' => 'Summary excluded from aggregate response',
                'institution_name' => 'Private institution name',
                'category' => 'Bribery',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'incident_date' => '2026-03-10',
                'approval_status' => 'approved',
                'visibility' => 'published',
                'published_at' => now()->subHour(),
                ...$overrides,
            ]);
        }
    }

    public function test_heatmap_includes_only_approved_published_summaries_and_excludes_private_or_withdrawn_records(): void
    {
        $user = User::factory()->create(['name' => 'Hidden Reporter Name', 'email' => 'secret@example.test']);

        // 5 valid published summaries in Dhaka.
        $this->createPublicSummaries(5, [
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'category' => 'Bribery',
            'incident_date' => '2026-02-15',
        ]);

        // Attach report + follow-ups + evidence for one reference: must still count ONCE, not multiple times.
        $linkedReport = Report::factory()->submitted()->create([
            'user_id' => $user->id,
            'status' => ReportStatus::Verified->value,
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'latitude' => 23.819999,
            'longitude' => 90.429999,
        ]);
        PublicCaseSummary::create([
            'reference' => $linkedReport->reference,
            'title' => 'Linked public case',
            'summary' => 'Approved summary',
            'category' => 'Bribery',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'incident_date' => '2026-02-16',
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now()->subHour(),
        ]);
        ReportFollowUp::create([
            'report_id' => $linkedReport->id,
            'user_id' => $user->id,
            'content' => 'Follow up note that must not duplicate incident count.',
            'idempotency_key' => (string) Str::uuid(),
            'submitted_at' => now(),
        ]);
        EvidenceItem::factory()->forReport($linkedReport)->create();

        // Excluded records: draft, under_review, rejected, unpublished, future published_at, withdrawn.
        Report::factory()->create(['status' => ReportStatus::Draft->value, 'division' => 'Khulna', 'district' => 'Khulna']);
        Report::factory()->submitted()->create(['status' => ReportStatus::UnderReview->value, 'division' => 'Khulna', 'district' => 'Khulna']);
        Report::factory()->submitted()->create(['status' => ReportStatus::Rejected->value, 'division' => 'Khulna', 'district' => 'Khulna']);
        $this->createPublicSummaries(6, ['division' => 'Sylhet', 'district' => 'Sylhet', 'approval_status' => 'pending', 'visibility' => 'hidden']);
        $this->createPublicSummaries(6, ['division' => 'Rajshahi', 'district' => 'Rajshahi', 'published_at' => now()->addDay()]);

        $response = $this->getJson(self::ENDPOINT)->assertOk();
        $data = $response->json('data');

        $this->assertSame(6, $data['summary']['total']);
        $this->assertSame(1, $data['summary']['publishable_regions']);
        $this->assertSame('district', $data['summary']['granularity']);
        $this->assertFalse($data['summary']['withheld']);
        $this->assertSame('Dhaka', $data['regions'][0]['district']);
        $this->assertSame(6, $data['regions'][0]['count']);

        // GeoJSON RFC 7946 ordering: [lng, lat], rounded centroid, never private coordinates.
        $coords = $data['geojson']['features'][0]['geometry']['coordinates'];
        $this->assertSame([90.4125, 23.8103], $coords);

        $raw = $response->getContent();
        $this->assertStringNotContainsString('Hidden Reporter Name', $raw);
        $this->assertStringNotContainsString('secret@example.test', $raw);
        $this->assertStringNotContainsString($linkedReport->reference, $raw);
        $this->assertStringNotContainsString($linkedReport->uuid, $raw);
        $this->assertStringNotContainsString('23.819999', $raw);
    }

    public function test_suppresses_small_groups_and_prevents_subtraction_reconstruction(): void
    {
        // Dhaka: 7 reports (above threshold), Gazipur: 3 reports (below threshold of 5).
        $this->createPublicSummaries(7, ['division' => 'Dhaka', 'district' => 'Dhaka']);
        $this->createPublicSummaries(3, ['division' => 'Dhaka', 'district' => 'Gazipur']);

        $response = $this->getJson(self::ENDPOINT)->assertOk();
        $data = $response->json('data');

        // Dhaka is publishable, Gazipur MUST be suppressed, and total MUST be null so 10 - 7 = 3 cannot be inferred.
        $this->assertNull($data['summary']['total']);
        $this->assertTrue($data['summary']['suppressed_regions_present']);
        $this->assertCount(1, $data['regions']);
        $this->assertSame('Dhaka', $data['regions'][0]['district']);
        $this->assertSame(7, $data['regions'][0]['count']);

        // Filtering directly for Gazipur must withhold everything safely.
        $gazipur = $this->getJson(self::ENDPOINT.'?division=Dhaka&district=Gazipur')->assertOk()->json('data');
        $this->assertTrue($gazipur['summary']['withheld']);
        $this->assertNull($gazipur['summary']['total']);
        $this->assertSame([], $gazipur['regions']);

        // Filtering for Dhaka where complement = 3 (1..4) must also withhold Dhaka to prevent complement reconstruction!
        $dhaka = $this->getJson(self::ENDPOINT.'?division=Dhaka&district=Dhaka')->assertOk()->json('data');
        $this->assertTrue($dhaka['summary']['withheld']);
        $this->assertNull($dhaka['summary']['total']);
        $this->assertSame([], $dhaka['regions']);
    }

    public function test_filtering_validation_legacy_spellings_missing_district_and_cache_invalidation(): void
    {
        $this->createPublicSummaries(5, [
            'division' => 'Chittagong',
            'district' => 'Comilla',
            'category' => 'Extortion',
            'incident_date' => '2026-04-05',
        ]);
        $this->createPublicSummaries(5, [
            'division' => 'Khulna',
            'district' => null,
            'category' => 'Hazard',
            'incident_date' => '2026-05-10',
        ]);

        // Legacy spelling match works when filtering canonical division & district.
        $filtered = $this->getJson(self::ENDPOINT.'?division=Chattogram&district=Cumilla&category=Extortion&start_date=2026-04-01&end_date=2026-04-30')
            ->assertOk()
            ->json('data');

        $this->assertSame(5, $filtered['summary']['total']);
        $this->assertSame('Cumilla', $filtered['regions'][0]['district']);

        // Division-only fallback for Khulna (district is null).
        $khulna = $this->getJson(self::ENDPOINT.'?division=Khulna&category=Hazard')
            ->assertOk()
            ->json('data');
        $this->assertSame(5, $khulna['summary']['total']);
        $this->assertSame('division', $khulna['summary']['granularity']);
        $this->assertNull($khulna['regions'][0]['district']);

        // Withdrawing one Cumilla summary invalidates cache immediately and hides the cluster (< 5).
        $oneCumilla = PublicCaseSummary::where('district', 'Comilla')->firstOrFail();
        $oneCumilla->update(['visibility' => 'hidden', 'published_at' => null]);

        $afterWithdraw = $this->getJson(self::ENDPOINT.'?division=Chattogram&district=Cumilla&category=Extortion')
            ->assertOk()
            ->json('data');
        $this->assertTrue($afterWithdraw['summary']['withheld']);
        $this->assertSame([], $afterWithdraw['regions']);

        // Invalid filter validation (date order, invalid division, mismatched district).
        $this->getJson(self::ENDPOINT.'?start_date=2026-05-10&end_date=2026-05-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->getJson(self::ENDPOINT.'?division=Dhaka&district=Sylhet')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('district');
    }

    public function test_heatmap_page_renders_bilingual_controls_and_never_exposes_key_when_disabled(): void
    {
        config([
            'maptiler.enabled' => false,
            'maptiler.public_key' => 'secret-should-not-appear-when-disabled',
        ]);

        $this->get(route('heatmap.index'))
            ->assertOk()
            ->assertSee(__('heatmap.heading'))
            ->assertSee(__('heatmap.privacy.heading'))
            ->assertDontSee('secret-should-not-appear-when-disabled');

        // When MapTiler is enabled with a public browser key, tile_url points to MapTiler and preserves key cleanly.
        config([
            'maptiler.enabled' => true,
            'maptiler.public_key' => 'mock-public-maptiler-token',
        ]);

        $this->withSession(['locale' => 'bn'])
            ->get(route('heatmap.index'))
            ->assertOk()
            ->assertSee('প্রকাশ্য ঘটনার তাপমানচিত্র')
            ->assertSee('api.maptiler.com\/maps\/', false);
    }

    public function test_place_search_returns_category_breakdown_and_handles_empty_place(): void
    {
        $this->createPublicSummaries(6, ['division' => 'Dhaka', 'district' => 'Dhaka', 'category' => 'Bribery']);
        $this->createPublicSummaries(5, ['division' => 'Dhaka', 'district' => 'Dhaka', 'category' => 'Corruption']);
        $this->createPublicSummaries(5, ['division' => 'Sylhet', 'district' => 'Sylhet', 'category' => 'Harassment']);

        $dhaka = $this->getJson(self::ENDPOINT.'?place=Dhaka')
            ->assertOk()
            ->json('data');

        $this->assertSame('Dhaka', $dhaka['search_location']['label']);
        $this->assertSame(11, $dhaka['summary']['total']);
        $this->assertCount(2, $dhaka['category_breakdown']);
        $this->assertSame('Bribery', $dhaka['category_breakdown'][0]['category']);
        $this->assertSame(6, $dhaka['category_breakdown'][0]['count']);
        $this->assertCount(2, $dhaka['regions'][0]['categories']);

        // Searching a valid Bangladesh district with 0 incidents returns search_location + empty=true.
        $emptyPlace = $this->getJson(self::ENDPOINT.'?place=Bandarban')
            ->assertOk()
            ->json('data');

        $this->assertSame('Bandarban', $emptyPlace['search_location']['label']);
        $this->assertTrue($emptyPlace['summary']['empty']);
        $this->assertSame([], $emptyPlace['regions']);
        $this->assertSame([], $emptyPlace['category_breakdown']);

        $this->get(route('heatmap.index'))
            ->assertOk()
            ->assertSee('heatmap-place')
            ->assertSee(__('heatmap.js.no_incident_title'));
    }
}
