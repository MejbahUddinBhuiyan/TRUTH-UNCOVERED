<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportStatusEndpointTest extends TestCase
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

    public function test_guest_cannot_submit_verification_decision(): void
    {
        $report = Report::factory()->submitted()->create();

        $this->post(route('admin.reports.status', $report), [
            'status' => 'under_review',
            'note' => 'Starting the administrative review.',
        ])->assertRedirect(route('login'));

        $this->assertSame(
            ReportStatus::Submitted,
            $report->fresh()->status
        );
    }

    public function test_citizen_cannot_change_report_status(): void
    {
        $citizen = User::factory()->create();
        $report = Report::factory()->submitted()->create();

        $this->actingAs($citizen)
            ->post(route('admin.reports.status', $report), [
                'status' => 'under_review',
                'note' => 'Unauthorized status change attempt.',
            ])
            ->assertForbidden();

        $this->assertSame(
            ReportStatus::Submitted,
            $report->fresh()->status
        );
    }

    public function test_admin_can_start_review_with_audit_history(): void
    {
        $admin = $this->createAdmin();
        $report = Report::factory()->submitted()->create();

        $before = $report->statusHistories()->count();

        $this->actingAs($admin)
            ->post(route('admin.reports.status', $report), [
                'status' => 'under_review',
                'note' => 'Initial review of incident information.',
            ])
            ->assertRedirect(route('admin.reports.show', $report))
            ->assertSessionHas('success');

        $this->assertSame(
            ReportStatus::UnderReview,
            $report->fresh()->status
        );

        $this->assertSame(
            $before + 1,
            $report->statusHistories()->count()
        );

        $this->assertDatabaseHas('report_status_histories', [
            'report_id' => $report->id,
            'changed_by' => $admin->id,
            'from_status' => 'submitted',
            'to_status' => 'under_review',
            'note' => 'Initial review of incident information.',
        ]);
    }

    public function test_admin_can_verify_without_publishing(): void
    {
        $report = Report::factory()->underReview()->create();

        $this->actingAs($this->createAdmin())
            ->post(route('admin.reports.status', $report), [
                'status' => 'verified',
                'note' => 'Report information and evidence reviewed.',
            ])
            ->assertRedirect(route('admin.reports.show', $report));

        $this->assertSame(
            ReportStatus::Verified,
            $report->fresh()->status
        );

        // Internal verification never publishes automatically.
        $this->assertFalse(
            PublicCaseSummary::query()
                ->where('reference', $report->reference)
                ->exists()
        );
    }

    public function test_admin_cannot_verify_submitted_report_directly(): void
    {
        $report = Report::factory()->submitted()->create();

        $before = $report->statusHistories()->count();

        $this->actingAs($this->createAdmin())
            ->post(route('admin.reports.status', $report), [
                'status' => 'verified',
                'note' => 'Attempt to skip the review stage.',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(
            ReportStatus::Submitted,
            $report->fresh()->status
        );

        $this->assertSame(
            $before,
            $report->statusHistories()->count()
        );
    }

    public function test_review_reason_is_required(): void
    {
        $report = Report::factory()->submitted()->create();

        $this->actingAs($this->createAdmin())
            ->post(route('admin.reports.status', $report), [
                'status' => 'under_review',
                'note' => '',
            ])
            ->assertSessionHasErrors('note');

        $this->assertSame(
            ReportStatus::Submitted,
            $report->fresh()->status
        );
    }

    public function test_admin_cannot_change_private_draft(): void
    {
        $report = Report::factory()->draft()->create();

        $this->actingAs($this->createAdmin())
            ->post(route('admin.reports.status', $report), [
                'status' => 'under_review',
                'note' => 'Trying to review an unsubmitted draft.',
            ])
            ->assertNotFound();

        $this->assertSame(
            ReportStatus::Draft,
            $report->fresh()->status
        );
    }

    public function test_unsupported_status_is_rejected(): void
    {
        $report = Report::factory()->underReview()->create();

        $this->actingAs($this->createAdmin())
            ->post(route('admin.reports.status', $report), [
                'status' => 'closed',
                'note' => 'Trying to bypass case lifecycle handling.',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(
            ReportStatus::UnderReview,
            $report->fresh()->status
        );
    }
}
