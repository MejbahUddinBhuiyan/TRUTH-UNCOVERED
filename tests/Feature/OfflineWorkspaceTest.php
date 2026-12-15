<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfflineWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_no_offline_account_context(): void
    {
        $response = $this->getJson(
            route('reports.offline-context')
        );

        $response
            ->assertOk()
            ->assertExactJson([
                'owner' => null,
            ]);

        $this->assertStringContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control')
        );
    }

    public function test_citizen_receives_only_own_account_context(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->getJson(route('reports.offline-context'));

        $response
            ->assertOk()
            ->assertExactJson([
                'owner' => (string) $user->getKey(),
            ]);

        $this->assertStringContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control')
        );

        $this->assertStringContainsString(
            'private',
            (string) $response->headers->get('Cache-Control')
        );
    }

    public function test_administrator_receives_no_citizen_vault_context(): void
    {
        $admin = User::factory()->create();

        $admin->forceFill([
            'is_admin' => true,
        ])->save();

        $this
            ->actingAs($admin)
            ->getJson(route('reports.offline-context'))
            ->assertOk()
            ->assertExactJson([
                'owner' => null,
            ]);
    }

    public function test_citizen_report_page_links_to_simplified_offline_reporting(): void
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->get(route('reports.create'))
            ->assertOk()
            ->assertSee('report-wizard')
            ->assertSee('data-simple-offline-link', false)
            ->assertSee('/offline-report.html', false)
            ->assertDontSee('data-offline-workspace', false);
    }

    public function test_administrator_report_page_does_not_contain_citizen_workspace(): void
    {
        $admin = User::factory()->create();

        $admin->forceFill([
            'is_admin' => true,
        ])->save();

        $this
            ->actingAs($admin)
            ->get(route('reports.create'))
            ->assertOk()
            ->assertDontSee(
                'data-simple-offline-link',
                false
            );
    }

    public function test_normal_citizen_pages_omit_legacy_recovery_and_keep_the_evidence_vault_in_both_languages(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->draft()->create(['user_id' => $user->id]);

        foreach (['en', 'bn'] as $locale) {
            foreach (['dashboard', 'reports.index', 'reports.create'] as $page) {
                $this->actingAs($user)->withSession(['locale' => $locale])->get(route($page))
                    ->assertOk()
                    ->assertSee('/offline-report.html', false)
                    ->assertDontSee('/offline-legacy.html', false)
                    ->assertDontSee('Offline Reporting Vault')
                    ->assertDontSee('Recover earlier saved drafts');
            }

            $this->withSession(['locale' => $locale])->get(route('reports.show', $report))
                ->assertOk()
                ->assertSee(route('evidence.index', $report), false);
            $this->get(route('evidence.index', $report))
                ->assertOk()
                ->assertSee(route('evidence.store', $report), false);
        }
    }
}
