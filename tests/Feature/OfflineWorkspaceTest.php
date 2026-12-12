<?php

namespace Tests\Feature;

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

    public function test_citizen_report_page_contains_offline_workspace(): void
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->get(route('reports.create'))
            ->assertOk()
            ->assertSee('report-wizard')
            ->assertSee('data-offline-workspace', false)
            ->assertSee('data-offline-mode="online"', false)
            ->assertSee(
                'data-offline-owner="'.$user->getKey().'"',
                false
            );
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
                'data-offline-workspace',
                false
            );
    }
}
