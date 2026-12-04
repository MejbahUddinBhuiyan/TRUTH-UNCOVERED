<?php

namespace Tests\Feature\Trust;

use App\Models\Institution;
use App\Models\TrustScoreAuditLog;
use App\Models\User;
use App\Models\VerifiedCaseOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPagesTest extends TestCase
{
    use RefreshDatabase;

    private function scored(string $name = 'Scored Fictional Office'): Institution
    {
        $institution = Institution::factory()->create(['name' => $name, 'division' => 'Dhaka', 'district' => 'Gazipur']);
        VerifiedCaseOutcome::factory()->for($institution)->count(5)->resolved()->create();

        return $institution->refresh();
    }

    public function test_dashboard_shows_database_figures(): void
    {
        $this->scored();
        Institution::factory()->create();

        $this->get('/trust')
            ->assertOk()
            ->assertSee(__('trust.dashboard.heading'))
            ->assertSee('Scored Fictional Office')
            ->assertSee('70.00');
    }

    public function test_institution_list_filters_and_paginates(): void
    {
        $this->scored('Findable Office');
        Institution::factory()->count(14)->create();

        $this->get('/trust/institutions?q=Findable')->assertOk()->assertSee('Findable Office');
        $this->get('/trust/institutions')->assertOk()->assertSee('?page=2', false);
        $this->get('/trust/institutions?division=Narnia')->assertSessionHasErrors('division');
    }

    public function test_profile_shows_score_breakdown_and_methodology_link(): void
    {
        $institution = $this->scored();

        $this->get('/trust/institutions/'.$institution->uuid)
            ->assertOk()
            ->assertSee('70.00')
            ->assertSee(__('trust.profile.breakdown'))
            ->assertSee(__('trust.profile.limitations'))
            ->assertSee(config('trust.version'));
    }

    public function test_profile_shows_insufficient_data_instead_of_a_number(): void
    {
        $institution = Institution::factory()->create();
        VerifiedCaseOutcome::factory()->for($institution)->count(2)->resolved()->create();

        $this->get('/trust/institutions/'.$institution->uuid)
            ->assertOk()
            ->assertSee(__('trust.status.insufficient_data'))
            ->assertSee('data-testid="insufficient-notice"', false)
            ->assertDontSee('data-testid="trust-score"', false);
    }

    public function test_inactive_profile_is_404(): void
    {
        $this->get('/trust/institutions/'.Institution::factory()->inactive()->create()->uuid)->assertNotFound();
    }

    public function test_methodology_page_shows_the_live_worked_example(): void
    {
        $this->get('/trust/methodology')
            ->assertOk()
            ->assertSee('64.71')
            ->assertSee('66.36')
            ->assertSee('58.09');
    }

    public function test_compare_page(): void
    {
        $a = $this->scored('Compare A');
        $b = $this->scored('Compare B');

        $this->get('/trust/compare')->assertOk()->assertSee(__('trust.compare.empty'));
        $this->get('/trust/compare?'.http_build_query(['institutions' => [$a->uuid, $b->uuid]]))
            ->assertOk()
            ->assertSee('#1')
            ->assertSee('Compare A')
            ->assertSee('Compare B');
    }

    public function test_pages_render_in_bangla(): void
    {
        $institution = $this->scored();

        $this->withSession(['locale' => 'bn'])
            ->get('/trust/institutions/'.$institution->uuid)
            ->assertOk()
            ->assertSee('কমিউনিটি ট্রাস্ট স্কোর')
            ->assertSee('৭০.০০')
            ->assertSee('গাজীপুর');

        $this->withSession(['locale' => 'bn'])->get('/trust')->assertOk()->assertSee('ট্রাস্ট স্কোর');
    }

    public function test_admin_pages_are_protected(): void
    {
        $this->get('/admin/trust')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())->get('/admin/trust')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/trust')
            ->assertOk()
            ->assertSee(__('trust.admin.heading'));
    }

    public function test_admin_can_manage_through_the_web(): void
    {
        $admin = User::factory()->admin()->create();
        $institution = $this->scored();

        $this->actingAs($admin)->get('/admin/trust/institutions/'.$institution->uuid)
            ->assertOk()
            ->assertSee($institution->uuid);

        $this->actingAs($admin)->post('/admin/trust/institutions/'.$institution->uuid.'/recalculate')
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertSame('manual_web', TrustScoreAuditLog::latest('id')->value('reason'));

        $this->actingAs($admin)->post('/admin/trust/outcomes', [
            'institution_uuid' => $institution->uuid,
            'verification_state' => 'verified',
            'outcome' => 'unresolved',
            'effective_date' => now()->toDateString(),
        ])->assertRedirect('/admin/trust/institutions/'.$institution->uuid);
        $this->assertSame(1, $institution->trustScore()->first()->unresolved_count);

        $this->actingAs($admin)->post('/admin/trust/institutions', [
            'name' => 'Web Created Office',
            'category' => 'police',
            'division' => 'Rangpur',
            'district' => 'Kurigram',
            'is_active' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('institutions', ['name' => 'Web Created Office', 'is_active' => true]);
    }

    public function test_navigation_links_to_trust_section(): void
    {
        $this->get('/')->assertOk()->assertSee(route('trust.dashboard'));
    }
}
