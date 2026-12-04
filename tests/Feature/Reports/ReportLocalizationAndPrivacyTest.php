<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportCategory;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\ReportDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class ReportLocalizationAndPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_and_bangla_report_making_translations_match(): void
    {
        $en = Arr::dot(require lang_path('en/report_making.php'));
        $bn = Arr::dot(require lang_path('bn/report_making.php'));

        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($bn))), 'Missing keys in Bangla');
        $this->assertSame([], array_values(array_diff(array_keys($bn), array_keys($en))), 'Missing keys in English');
    }

    public function test_report_pages_render_in_english_and_bangla(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->for($user)->submitted('TU-REP-2026-000123')->create([
            'title' => 'Fictional Bilingual Report',
        ]);

        $this->actingAs($user)
            ->get('/reports/create')
            ->assertOk()
            ->assertSee('Tell us what happened.');

        $this->actingAs($user)
            ->withSession(['locale' => 'bn'])
            ->get('/reports/create')
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('কী ঘটেছে আমাদের জানান।');

        $this->actingAs($user)
            ->withSession(['locale' => 'bn'])
            ->get("/reports/{$report->uuid}")
            ->assertOk()
            ->assertSee('অগ্রগতির ধাপসমূহ');
    }

    public function test_submitting_private_report_does_not_publish_to_public_directory(): void
    {
        $user = User::factory()->create([
            'name' => 'Secret Reporter Name',
            'email' => 'secret-reporter@example.test',
        ]);

        $this->actingAs($user)->post('/reports', [
            'action' => 'submit',
            'title' => 'Strictly Private Citizen Report',
            'category' => ReportCategory::Harassment->value,
            'description' => 'Fictional private incident narrative that must never auto-publish.',
            'incident_date' => now()->subDay()->format('Y-m-d'),
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'identity_preference' => 'anonymous',
        ])->assertRedirect();

        $this->assertDatabaseCount('reports', 1);
        $this->assertSame(0, PublicCaseSummary::count());

        $this->get('/public-reports')
            ->assertOk()
            ->assertDontSee('Strictly Private Citizen Report')
            ->assertDontSee('Secret Reporter Name');

        $this->getJson('/api/v1/public/reports')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_report_demo_seeder_is_idempotent(): void
    {
        $this->seed(ReportDemoSeeder::class);
        $firstCount = Report::count();

        $this->seed(ReportDemoSeeder::class);

        $this->assertSame(3, $firstCount);
        $this->assertSame($firstCount, Report::count());
    }
}
