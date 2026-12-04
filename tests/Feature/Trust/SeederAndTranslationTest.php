<?php

namespace Tests\Feature\Trust;

use App\Models\Institution;
use App\Models\InstitutionTrustScore;
use App\Models\User;
use App\Models\VerifiedCaseOutcome;
use Database\Seeders\TrustDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class SeederAndTranslationTest extends TestCase
{
    use RefreshDatabase;

    private function score(string $key): ?InstitutionTrustScore
    {
        return Institution::where('uuid', TrustDemoSeeder::institutionUuid($key))->first()->trustScore;
    }

    public function test_demo_seeder_produces_the_documented_results(): void
    {
        $this->seed(TrustDemoSeeder::class);

        $this->assertSame(68.34, $this->score('riverbend-land')->score);
        $this->assertSame(47.2, $this->score('greenfield-health')->score);
        $this->assertSame(76.21, $this->score('riverside-up')->score);
        $this->assertSame('insufficient_data', $this->score('lakeside-municipal')->status->value);
        $this->assertSame('no_data', $this->score('hilltop-school')->status->value);
        $this->assertSame(5, $this->score('northern-power')->eligible_case_count, 'Duplicates must count once.');
        $this->assertSame(63.08, $this->score('coastal-ferry')->score);
        $this->assertSame(3, $this->score('coastal-ferry')->resolved_count, 'Latest record of the changed case decides.');
        $this->assertSame('no_data', $this->score('passport-desk')->status->value);

        $this->assertTrue(User::where('email', TrustDemoSeeder::ADMIN_EMAIL)->first()->isAdmin());
    }

    public function test_demo_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(TrustDemoSeeder::class);
        $institutions = Institution::count();
        $outcomes = VerifiedCaseOutcome::count();

        $this->seed(TrustDemoSeeder::class);

        $this->assertSame($institutions, Institution::count());
        $this->assertSame($outcomes, VerifiedCaseOutcome::count());
        $this->assertSame(68.34, $this->score('riverbend-land')->score);
    }

    public function test_every_seeded_name_is_marked_fictional(): void
    {
        $this->seed(TrustDemoSeeder::class);

        Institution::all()->each(fn ($i) => $this->assertStringContainsString('(Fictional', $i->name));
        $this->assertSame(0, VerifiedCaseOutcome::where('is_synthetic', false)->count());
    }

    public function test_english_and_bangla_files_have_the_same_keys(): void
    {
        $en = Arr::dot(require lang_path('en/trust.php'));
        $bn = Arr::except(require lang_path('bn/trust.php'), ['division_names', 'district_names']);
        $bn = Arr::dot($bn);

        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($bn))), 'Missing in Bangla');
        $this->assertSame([], array_values(array_diff(array_keys($bn), array_keys($en))), 'Missing in English');
    }

    public function test_every_district_has_a_bangla_name(): void
    {
        $bn = require lang_path('bn/trust.php');
        $districts = array_merge(...array_values(config('bangladesh.divisions')));

        $this->assertCount(64, $districts);
        foreach ($districts as $district) {
            $this->assertArrayHasKey($district, $bn['district_names']);
        }
        $this->assertCount(8, $bn['division_names']);
    }
}
