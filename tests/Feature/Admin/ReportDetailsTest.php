<?php

namespace Tests\Feature\Admin;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportDetailsTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $admin = User::factory()->create();

        $admin->forceFill([
            'is_admin' => true,
        ])->save();

        return $admin;
    }

    public function test_guest_cannot_view_report_details(): void
    {
        $report = Report::factory()->submitted()->create();

        $this->get(route('admin.reports.show', $report))
            ->assertRedirect(route('login'));
    }

    public function test_citizen_cannot_view_admin_report_details(): void
    {
        $report = Report::factory()->submitted()->create();
        $citizen = User::factory()->create();

        $this->actingAs($citizen)
            ->get(route('admin.reports.show', $report))
            ->assertForbidden();
    }

    public function test_admin_can_view_submitted_report_details(): void
    {
        $report = Report::factory()->submitted()->create([
            'title' => 'Fictional Submitted Incident',
            'description' => 'A fictional report for testing.',
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('admin.reports.show', $report))
            ->assertOk()
            ->assertSee('Fictional Submitted Incident')
            ->assertSee('A fictional report for testing.')
            ->assertSee($report->reference);
    }

    public function test_admin_cannot_review_private_draft(): void
    {
        $report = Report::factory()->draft()->create([
            'title' => 'Private Draft Example',
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('admin.reports.show', $report))
            ->assertNotFound();
    }

    public function test_unknown_report_returns_404(): void
    {
        $this->actingAs($this->createAdmin())
            ->get(route(
                'admin.reports.show',
                (string) Str::uuid()
            ))
            ->assertNotFound();
    }
}
