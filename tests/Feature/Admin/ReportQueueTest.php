<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportCategory;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportQueueTest extends TestCase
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

    public function test_guests_cannot_access_report_queue(): void
    {
        $this->get(route('admin.reports.index'))
            ->assertRedirect(route('login'));
    }

    public function test_ordinary_citizens_cannot_access_report_queue(): void
    {
        $citizen = User::factory()->create();

        $this->actingAs($citizen)
            ->get(route('admin.reports.index'))
            ->assertForbidden();
    }

    public function test_admin_can_view_queue_but_not_private_drafts(): void
    {
        Report::factory()->draft()->create([
            'title' => 'Private Draft Example',
        ]);

        Report::factory()->submitted()->create([
            'title' => 'Submitted Report Example',
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Submitted Report Example')
            ->assertDontSee('Private Draft Example');
    }

    public function test_admin_can_search_and_filter_reports(): void
    {
        Report::factory()->submitted()->create([
            'title' => 'Fictional River Permit',
            'category' => ReportCategory::Bribery->value,
            'division' => 'Dhaka',
        ]);

        Report::factory()->submitted()->create([
            'title' => 'Fictional Road Complaint',
            'category' => ReportCategory::Corruption->value,
            'division' => 'Rajshahi',
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('admin.reports.index', [
                'search' => 'River',
                'category' => ReportCategory::Bribery->value,
                'division' => 'Dhaka',
            ]))
            ->assertOk()
            ->assertSee('Fictional River Permit')
            ->assertDontSee('Fictional Road Complaint');
    }

    public function test_admin_can_filter_by_report_status(): void
    {
        Report::factory()->submitted()->create([
            'title' => 'Pending Target Report',
        ]);

        Report::factory()->underReview()->create([
            'title' => 'Review Target Report',
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('admin.reports.index', [
                'status' => 'under_review',
            ]))
            ->assertOk()
            ->assertSee('Review Target Report')
            ->assertDontSee('Pending Target Report');
    }

    public function test_oldest_and_newest_sorting(): void
    {
        Report::factory()->submitted()->create([
            'title' => 'Older Fictional Report',
            'submitted_at' => now()->subDays(10),
        ]);

        Report::factory()->submitted()->create([
            'title' => 'Newer Fictional Report',
            'submitted_at' => now()->subDay(),
        ]);

        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'sort' => 'oldest',
            ]))
            ->assertOk()
            ->assertSeeInOrder([
                'Older Fictional Report',
                'Newer Fictional Report',
            ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'sort' => 'newest',
            ]))
            ->assertOk()
            ->assertSeeInOrder([
                'Newer Fictional Report',
                'Older Fictional Report',
            ]);
    }

    public function test_invalid_sort_is_rejected(): void
    {
        $this->actingAs($this->createAdmin())
            ->from(route('admin.reports.index'))
            ->get(route('admin.reports.index', [
                'sort' => 'invalid_column',
            ]))
            ->assertSessionHasErrors('sort');
    }

    public function test_pagination_preserves_selected_filters(): void
    {
        for ($i = 1; $i <= 17; $i++) {
            Report::factory()->submitted()->create([
                'title' => 'Fictional Report '.$i,
            ]);
        }

        $response = $this->actingAs($this->createAdmin())
            ->get(route('admin.reports.index', [
                'status' => 'submitted',
                'sort' => 'oldest',
            ]));

        $response->assertOk();

        $reports = $response->viewData('reports');

        $this->assertSame(17, $reports->total());
        $this->assertSame(15, $reports->count());

        $this->assertStringContainsString(
            'status=submitted',
            $reports->url(2)
        );

        $this->assertStringContainsString(
            'sort=oldest',
            $reports->url(2)
        );
    }
}
