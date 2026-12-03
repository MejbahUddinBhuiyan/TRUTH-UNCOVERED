<?php

namespace Tests\Feature;

use App\Models\PublicCaseSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicReportLocalizationTest extends TestCase
{
    use RefreshDatabase;

    private function createReport(
        string $reference,
        array $attributes = []
    ): PublicCaseSummary {
        return PublicCaseSummary::create(array_merge([
            'reference' => $reference,
            'title' => 'Fictional Road Hazard',
            'summary' => 'A fictional incident for testing.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'incident_date' => now()->subDays(5)->toDateString(),
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_english_directory_interface(): void
    {
        $this->createReport('TU-LANG-001');

        $this->get('/public-reports')
            ->assertOk()
            ->assertSee('Public Verified Report Directory')
            ->assertSee('Search public reports')
            ->assertSee('All categories')
            ->assertSee('All divisions')
            ->assertSee('Apply Filters')
            ->assertSee('View Details');
    }

    public function test_bangla_directory_interface(): void
    {
        $this->createReport('TU-LANG-002');

        $this->withSession(['locale' => 'bn'])
            ->get('/public-reports')
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('প্রকাশিত প্রতিবেদনের তালিকা')
            ->assertSee('ঘটনার ধরন')
            ->assertSee('সব বিভাগ')
            ->assertSee('ঝুঁকি')
            ->assertSee('ঢাকা')
            ->assertSee('বিস্তারিত দেখুন')
            ->assertSee('Fictional Road Hazard');
    }

    public function test_bangla_filters_keep_database_values(): void
    {
        $this->createReport('TU-LANG-003');

        $this->createReport('TU-LANG-004', [
            'title' => 'Fictional Service Complaint',
            'category' => 'Bribery',
            'division' => 'Sylhet',
        ]);

        $this->withSession(['locale' => 'bn'])
            ->get(
                '/public-reports?category=Hazard&division=Dhaka'
            )
            ->assertOk()
            ->assertSee('Fictional Road Hazard')
            ->assertDontSee('Fictional Service Complaint')
            ->assertSee('value="Hazard"', false)
            ->assertSee('value="Dhaka"', false);
    }

    public function test_bangla_empty_results_message(): void
    {
        $this->withSession(['locale' => 'bn'])
            ->get('/public-reports?search=nonexistentreport')
            ->assertOk()
            ->assertSee('কোনো প্রতিবেদন পাওয়া যায়নি')
            ->assertSee('ফিল্টার মুছে ফেলুন');
    }

    public function test_bangla_pagination(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->createReport(
                'TU-LANG-'.str_pad(
                    (string) $i,
                    3,
                    '0',
                    STR_PAD_LEFT
                )
            );
        }

        $this->withSession(['locale' => 'bn'])
            ->get('/public-reports')
            ->assertOk()
            ->assertSee('পরবর্তী পৃষ্ঠা')
            ->assertSee('পৃষ্ঠা 1 / 2')
            ->assertSee('page=2');
    }

    public function test_invalid_date_range_has_bangla_error(): void
    {
        $this->withSession(['locale' => 'bn'])
            ->from('/public-reports')
            ->get(
                '/public-reports'
                .'?from=2026-12-31&to=2026-01-01'
            )
            ->assertRedirect('/public-reports')
            ->assertSessionHasErrors([
                'to' => 'শেষ তারিখ শুরুর তারিখের আগে হতে পারবে না।',
            ]);
    }
}
