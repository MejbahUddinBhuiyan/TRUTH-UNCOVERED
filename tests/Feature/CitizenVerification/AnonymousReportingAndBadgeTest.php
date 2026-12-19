<?php

namespace Tests\Feature\CitizenVerification;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\InstitutionTrustScore;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use App\Services\CitizenVerification\VerificationReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\CitizenVerification\Concerns\UsesIdentityVault;
use Tests\TestCase;

class AnonymousReportingAndBadgeTest extends TestCase
{
    use RefreshDatabase;
    use UsesIdentityVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityVault();
        Notification::fake();
    }

    private function reportPayload(string $identity): array
    {
        return [
            'action' => 'submit',
            'title' => 'Fictional irregular service fee',
            'category' => ReportCategory::Bribery->value,
            'description' => 'Fictional detailed narrative explaining an irregular fee request at a local service counter.',
            'incident_date' => now()->subDays(2)->format('Y-m-d'),
            'division' => 'Dhaka',
            'district' => 'Gazipur',
            'identity_preference' => $identity,
        ];
    }

    private function publish(Report $report): PublicCaseSummary
    {
        return PublicCaseSummary::create([
            'reference' => $report->reference,
            'title' => 'Fictional public summary',
            'summary' => 'Fictional sanitized summary for testing.',
            'category' => 'bribery',
            'division' => 'Dhaka',
            'approval_status' => 'approved',
            'visibility' => 'published',
            'published_at' => now()->subHour(),
        ]);
    }

    private function verifiedCitizen(): User
    {
        $user = User::factory()->create(['name' => 'Fictional Verified Reporter', 'email' => 'verified-reporter@example.test']);
        $this->approvedFor($user, $this->admin());

        return $user->fresh();
    }

    public function test_anonymous_is_the_default_and_ownership_stays_private(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->draft()->create(['user_id' => $user->id, 'identity_preference' => null]);

        $this->assertSame(IdentityDisplayMode::Anonymous, $report->fresh()->identity_preference);
        $this->assertSame($user->id, $report->fresh()->user_id);

        $this->actingAs($user)->get(route('reports.create'))
            ->assertOk()
            ->assertSee('Public report preview')
            ->assertSee('Anonymous Citizen')
            ->assertSee('Your account remains associated with the report privately');
    }

    public function test_unverified_and_verified_citizens_can_submit_anonymously(): void
    {
        $unverified = User::factory()->create();
        $verified = $this->verifiedCitizen();

        foreach ([$unverified, $verified] as $user) {
            $this->actingAs($user)->post('/reports', $this->reportPayload('anonymous'))->assertSessionHasNoErrors();
        }

        $this->assertSame(2, Report::where('status', ReportStatus::Submitted->value)->where('identity_preference', 'anonymous')->count());
        $this->assertTrue($verified->fresh()->isVerifiedCitizen(), 'Submitting anonymously does not touch verification.');
    }

    public function test_verified_citizen_attribution_requires_a_current_badge(): void
    {
        $unverified = User::factory()->create();

        $this->actingAs($unverified)->post('/reports', $this->reportPayload('verified_citizen'))
            ->assertSessionHasErrors('identity_preference');
        $this->assertSame(0, Report::where('status', ReportStatus::Submitted->value)->count());

        $verified = $this->verifiedCitizen();
        $this->actingAs($verified)->post('/reports', $this->reportPayload('verified_citizen'))->assertSessionHasNoErrors();
        $this->assertSame(1, Report::where('status', ReportStatus::Submitted->value)->count());
    }

    public function test_verified_citizen_report_still_goes_through_normal_review(): void
    {
        $verified = $this->verifiedCitizen();
        $this->actingAs($verified)->post('/reports', $this->reportPayload('anonymous'));

        $report = Report::firstOrFail();
        $this->assertSame(ReportStatus::Submitted, $report->status, 'A badge never auto-verifies or publishes a report.');
        $this->assertNull($report->publicSummary);
    }

    public function test_public_page_and_api_never_expose_an_anonymous_reporter(): void
    {
        $verified = $this->verifiedCitizen();
        $report = Report::factory()->submitted()->create(['user_id' => $verified->id, 'identity_preference' => 'anonymous']);
        $this->publish($report);

        $html = $this->get(route('public-reports.show', $report->reference))
            ->assertOk()
            ->assertSee('Anonymous Citizen')
            ->assertDontSee('Verified Citizen')
            ->getContent();

        $json = $this->getJson('/api/v1/public/reports/'.$report->reference)->assertOk()->getContent();
        $list = $this->getJson('/api/v1/public/reports')->assertOk()->getContent();
        $directory = $this->get(route('public-reports.index'))->getContent();

        foreach ([$html, $json, $list, $directory] as $body) {
            $this->assertStringNotContainsString($verified->name, $body);
            $this->assertStringNotContainsString($verified->email, $body);
            $this->assertStringNotContainsString('"user_id"', $body);
            $this->assertStringNotContainsString('TU-VER-', $body);
            $this->assertStringNotContainsString('citizen/verification', $body);
        }

        $this->withSession(['locale' => 'bn'])->get(route('public-reports.show', $report->reference))
            ->assertSee('পরিচয় গোপন রাখা নাগরিক');
    }

    public function test_verified_attribution_shows_only_a_badge_and_falls_back_after_revocation(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['name' => 'Fictional Named Person']);
        $request = $this->approvedFor($user, $admin);
        $report = Report::factory()->submitted()->create(['user_id' => $user->id, 'identity_preference' => 'verified_citizen']);
        $this->publish($report);

        $this->get(route('public-reports.show', $report->reference))
            ->assertSee('Verified Citizen')
            ->assertDontSee('Fictional Named Person')
            ->assertDontSee($user->email);

        app(VerificationReviewService::class)->revoke($request, $admin, $request->fresh()->version, 'Fictional revocation for testing.');

        $this->get(route('public-reports.show', $report->reference))
            ->assertSee('Anonymous Citizen')
            ->assertDontSee('Verified Citizen');
    }

    public function test_pseudonymous_reports_are_also_anonymous_publicly(): void
    {
        $report = Report::factory()->submitted()->create(['identity_preference' => 'pseudonymous']);
        $this->publish($report);

        $this->get(route('public-reports.show', $report->reference))->assertSee('Anonymous Citizen');
    }

    public function test_badge_appears_only_for_currently_verified_citizens(): void
    {
        $admin = $this->admin();
        $none = User::factory()->create();
        $emailOnly = User::factory()->create(['email_verified_at' => now()]);
        $pending = User::factory()->create();
        $this->submitFor($pending);
        $rejected = User::factory()->create();
        $r = $this->underReviewFor($rejected, $admin);
        app(VerificationReviewService::class)->reject($r, $admin, $r->version, 'other', 'Fictional rejection message.', null);
        $approved = User::factory()->create();
        $this->approvedFor($approved, $admin);

        foreach ([$none, $emailOnly, $pending, $rejected] as $user) {
            $this->assertFalse($user->fresh()->isVerifiedCitizen());
            $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('An administrator has manually reviewed');
        }

        $this->actingAs($approved)->get(route('dashboard'))->assertOk()->assertSee('Verified Citizen');
        $this->withSession(['locale' => 'bn'])->get(route('dashboard'))->assertSee('যাচাইকৃত নাগরিক');
        $this->get(route('citizen.verification.index'))->assertSee('যাচাইকৃত নাগরিক');
    }

    public function test_badge_does_not_change_trust_scores_or_moderation(): void
    {
        $verified = $this->verifiedCitizen();

        $this->assertSame(0, InstitutionTrustScore::count());
        $this->assertFalse($verified->isAdmin());
    }
}
