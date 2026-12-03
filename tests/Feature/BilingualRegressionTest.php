<?php

namespace Tests\Feature;

use App\Models\PublicCaseSummary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BilingualRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function createReport(
        string $reference,
        array $attributes = []
    ): PublicCaseSummary {
        return PublicCaseSummary::create(array_merge([
            'reference' => $reference,
            'title' => 'Fictional Road Hazard',
            'summary' => 'An approved fictional summary.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'incident_date' => now()->subDays(5)->toDateString(),
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now()->subDay(),
        ], $attributes));
    }

    public function test_language_switch_preserves_directory_filters(): void
    {
        $this->createReport('TU-REG-001');

        $url = '/public-reports?category=Hazard&division=Dhaka';

        $this->from($url)
            ->post('/language', [
                'locale' => 'bn',
            ])
            ->assertRedirect($url)
            ->assertSessionHas('locale', 'bn');

        $this->get($url)
            ->assertOk()
            ->assertSee('প্রকাশিত প্রতিবেদনের তালিকা')
            ->assertSee('Fictional Road Hazard')
            ->assertSee('value="Hazard"', false)
            ->assertSee('value="Dhaka"', false);
    }

    public function test_bangla_works_across_pages_and_logout(): void
    {
        $this->createReport('TU-REG-002');

        $this->withSession(['locale' => 'bn']);

        $this->get('/')
            ->assertOk()
            ->assertSee('আপনার কণ্ঠস্বর গুরুত্বপূর্ণ');

        $this->get('/login')
            ->assertOk()
            ->assertSee('লগইন করুন');

        $this->get('/public-reports')
            ->assertOk()
            ->assertSee('প্রকাশিত প্রতিবেদনের তালিকা');

        $this->get('/public-reports/TU-REG-002')
            ->assertOk()
            ->assertSee('ঘটনার সারসংক্ষেপ');

        $user = User::factory()->create([
            'name' => 'Example Citizen',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('স্বাগতম, Example Citizen');

        $this->post('/logout')
            ->assertRedirect(route('home'))
            ->assertSessionHas('locale', 'bn');

        $this->assertGuest();

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="bn">', false);
    }

    public function test_private_reports_remain_hidden_in_both_languages(): void
    {
        $this->createReport('TU-REG-PUBLIC');

        $this->createReport('TU-REG-PRIVATE', [
            'title' => 'Private Pending Example',
            'approval_status' => 'pending',
            'visibility' => 'hidden',
            'published_at' => null,
        ]);

        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['locale' => $locale]);

            $this->get('/public-reports')
                ->assertOk()
                ->assertSee('TU-REG-PUBLIC')
                ->assertDontSee('TU-REG-PRIVATE');

            $this->get('/public-reports/TU-REG-PRIVATE')
                ->assertNotFound();
        }

        $this->get('/api/v1/public/reports')
            ->assertOk()
            ->assertSee('TU-REG-PUBLIC')
            ->assertDontSee('TU-REG-PRIVATE');
    }

    public function test_report_text_is_safely_escaped(): void
    {
        $this->createReport('TU-REG-SAFE', [
            'title' => '<script>alert(1)</script>',
        ]);

        $this->withSession(['locale' => 'bn'])
            ->get('/public-reports/TU-REG-SAFE')
            ->assertOk()
            ->assertSee(
                '&lt;script&gt;alert(1)&lt;/script&gt;',
                false
            )
            ->assertDontSee(
                '<script>alert(1)</script>',
                false
            );
    }
}
