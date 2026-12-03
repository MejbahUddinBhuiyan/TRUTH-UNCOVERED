<?php

namespace Tests\Feature;

use App\Models\PublicCaseSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicReportDetailLocalizationTest extends TestCase
{
    use RefreshDatabase;

    private function createReport(
        string $reference,
        array $attributes = []
    ): PublicCaseSummary {
        return PublicCaseSummary::create(array_merge([
            'reference' => $reference,
            'title' => 'Fictional Road Safety Case',
            'summary' => 'A fictional incident for localization testing.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'institution_name' => 'Example Local Office',
            'incident_date' => now()->subDays(5)->toDateString(),
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_english_report_details(): void
    {
        $this->createReport('TU-DETAIL-101');

        $this->get('/public-reports/TU-DETAIL-101')
            ->assertOk()
            ->assertSee('Incident Summary')
            ->assertSee('Report Information')
            ->assertSee('Approved for publication')
            ->assertSee('Back to All Reports')
            ->assertSee('Fictional Road Safety Case');
    }

    public function test_bangla_report_details(): void
    {
        $this->createReport('TU-DETAIL-102');

        $this->withSession(['locale' => 'bn'])
            ->get('/public-reports/TU-DETAIL-102')
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('ঘটনার সারসংক্ষেপ')
            ->assertSee('প্রতিবেদনের তথ্য')
            ->assertSee('প্রকাশের জন্য অনুমোদিত')
            ->assertSee('ঘটনার ধরন')
            ->assertSee('ঝুঁকি')
            ->assertSee('ঢাকা')
            ->assertSee('সব প্রতিবেদন দেখুন');
    }

    public function test_original_report_content_is_preserved(): void
    {
        $this->createReport('TU-DETAIL-103', [
            'title' => 'Original Fictional Case Title',
            'summary' => 'Original approved incident description.',
        ]);

        $this->withSession(['locale' => 'bn'])
            ->get('/public-reports/TU-DETAIL-103')
            ->assertOk()
            ->assertSee('Original Fictional Case Title')
            ->assertSee('Original approved incident description.');
    }

    public function test_private_report_remains_inaccessible(): void
    {
        $this->createReport('TU-DETAIL-104', [
            'approval_status' => 'pending',
            'visibility' => 'hidden',
            'published_at' => null,
        ]);

        $this->withSession(['locale' => 'bn'])
            ->get('/public-reports/TU-DETAIL-104')
            ->assertNotFound();
    }
}
