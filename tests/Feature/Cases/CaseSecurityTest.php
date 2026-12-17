<?php

namespace Tests\Feature\Cases;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Services\AdminReportLifecycleService;
use App\Services\Reports\ReportFollowUpService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaseSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_citizen_and_administrator_case_html_and_json_forbid_response_storage(): void
    {
        $report = Report::factory()->submitted()->create(['status' => ReportStatus::Verified]);
        $admin = User::factory()->admin()->create();
        foreach ([
            [$report->user, 'reports.case', false],
            [$report->user, 'reports.tracking', true],
            [$admin, 'admin.reports.show', false],
            [$admin, 'admin.reports.tracking', true],
        ] as [$viewer, $route, $json]) {
            $this->actingAs($viewer);
            $response = $json ? $this->getJson(route($route, $report)) : $this->get(route($route, $report));
            $response->assertOk();
            $cacheControl = $response->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cacheControl);
            $this->assertStringContainsString('no-store', $cacheControl);
        }
    }

    public function test_follow_up_post_requires_a_valid_csrf_token_before_any_write(): void
    {
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $report = Report::factory()->submitted()->create()->fresh();
        $original = $report->getRawOriginal();
        $payload = [
            'content' => 'Fictional supporting facts protected by the ordinary CSRF middleware.',
            'idempotency_key' => (string) Str::uuid(),
        ];
        $this->actingAs($report->user)->withSession(['_token' => 'fictional-follow-up-csrf-95271']);
        $this->postJson(route('reports.follow-ups.store', $report), $payload)->assertStatus(419);
        $this->assertDatabaseCount('report_follow_ups', 0);
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->postJson(route('reports.follow-ups.store', $report), [
            ...$payload, '_token' => 'fictional-follow-up-csrf-95271',
        ])->assertCreated();
        $this->assertDatabaseCount('report_follow_ups', 1);
        $this->assertSame($original, $report->fresh()->getRawOriginal());
    }

    public function test_follow_up_text_has_no_mutation_routes_for_another_citizen(): void
    {
        $report = Report::factory()->submitted()->create();
        $followUp = app(ReportFollowUpService::class)->submit($report, $report->user, [
            'content' => 'Fictional immutable supporting information from the original owner.',
            'idempotency_key' => (string) Str::uuid(),
        ])['follow_up'];
        $original = $followUp->fresh()->getRawOriginal();
        $this->actingAs(User::factory()->create());
        $url = route('reports.follow-ups.store', $report).'/'.$followUp->uuid;
        $this->patchJson($url, ['content' => 'Fictional attempted unauthorized replacement.'])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->assertSame($original, $followUp->fresh()->getRawOriginal());
        $this->assertDatabaseCount('report_follow_ups', 1);
    }

    public function test_logout_revokes_citizen_and_administrator_case_endpoints(): void
    {
        $report = Report::factory()->submitted()->create();
        foreach ([
            [$report->user, 'reports.case', 'reports.tracking'],
            [User::factory()->admin()->create(), 'admin.reports.show', 'admin.reports.tracking'],
        ] as [$viewer, $htmlRoute, $jsonRoute]) {
            $this->actingAs($viewer)->get(route($htmlRoute, $report))->assertOk();
            $this->post(route('logout'))->assertRedirect(route('home'));
            $this->assertGuest();
            $this->get(route($htmlRoute, $report))->assertRedirect(route('login'))->assertDontSee($report->title);
            $this->getJson(route($jsonRoute, $report))->assertUnauthorized()->assertDontSee($report->title);
        }
        $this->assertDatabaseCount('report_follow_ups', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
    }

    public function test_xss_text_is_escaped_and_private_notes_are_excluded_from_owner_and_public_projections(): void
    {
        $report = Report::factory()->submitted()->create(['status' => ReportStatus::Verified]);
        $owner = $report->user;
        $admin = User::factory()->admin()->create();
        $explanation = 'Fictional public explanation <img src=x onerror="window.caseXss=1"> remains text.';
        $privateNotes = 'FICTIONAL-PRIVATE-CASE-NOTE-18572 <svg onload="window.caseXss=2">text</svg>';
        $content = 'Fictional supporting information <script>window.caseXss=3</script> remains text.';
        $lifecycle = app(AdminReportLifecycleService::class);
        $lifecycle->transitionCase($report, $admin, CaseStage::UnderInvestigation,
            $explanation, $privateNotes, $lifecycle->caseRevision($report));
        $original = $report->fresh()->getRawOriginal();
        app(ReportFollowUpService::class)->submit($report, $owner, [
            'content' => $content, 'idempotency_key' => (string) Str::uuid(),
        ]);
        $this->assertSame($original, $report->fresh()->getRawOriginal());
        $this->assertSame(1, ReportFollowUp::query()->count());
        $this->assertDatabaseCount('public_case_summaries', 0);

        $this->actingAs($admin)->get(route('admin.reports.show', $report))->assertOk()
            ->assertSee($explanation)->assertSee($privateNotes)->assertSee($content)
            ->assertDontSee($explanation, false)->assertDontSee($privateNotes, false)->assertDontSee($content, false);
        $this->actingAs($owner)->get(route('reports.case', $report))->assertOk()
            ->assertSee($explanation)->assertSee($content)->assertDontSee('FICTIONAL-PRIVATE-CASE-NOTE-18572')
            ->assertDontSee($explanation, false)->assertDontSee($content, false);
        $this->getJson(route('reports.tracking', $report))->assertOk()
            ->assertDontSee('FICTIONAL-PRIVATE-CASE-NOTE-18572')->assertDontSee($admin->email)
            ->assertJsonMissingPath('data.case_revision');

        PublicCaseSummary::query()->create([
            'reference' => $report->reference, 'title' => 'Fictional safe public summary',
            'summary' => 'Fictional approved public information only.', 'category' => $report->category->value,
            'division' => 'Dhaka', 'approval_status' => 'approved', 'visibility' => 'published',
            'published_at' => now()->subMinute(),
        ]);
        foreach ([route('public-reports.show', $report->reference), '/api/v1/public/reports/'.$report->reference] as $url) {
            $this->get($url)->assertOk()->assertDontSee('FICTIONAL-PRIVATE-CASE-NOTE-18572')
                ->assertDontSee('Fictional public explanation')->assertDontSee('Fictional supporting information');
        }
    }
}
