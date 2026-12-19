<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminReportVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminReportVerificationServiceTest extends TestCase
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

    public function test_admin_can_start_review_and_record_history(): void
    {
        $admin = $this->createAdmin();
        $report = Report::factory()->submitted()->create();

        $updated = app(AdminReportVerificationService::class)
            ->transition(
                $report,
                $admin,
                ReportStatus::UnderReview,
                'Starting review of the submitted report.'
            );

        $this->assertSame(
            ReportStatus::UnderReview,
            $updated->status
        );

        $history = $updated->statusHistories()
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(
            ReportStatus::Submitted,
            $history->from_status
        );

        $this->assertSame(
            ReportStatus::UnderReview,
            $history->to_status
        );

        $this->assertEquals(
            $admin->id,
            $history->changed_by
        );

        $this->assertSame(
            'Starting review of the submitted report.',
            $history->note
        );
    }

    public function test_admin_can_verify_without_publication(): void
    {
        $admin = $this->createAdmin();

        $report = Report::factory()
            ->underReview()
            ->create();

        $updated = app(AdminReportVerificationService::class)
            ->transition(
                $report,
                $admin,
                ReportStatus::Verified,
                'Reviewed the submitted incident information.'
            );

        $this->assertSame(
            ReportStatus::Verified,
            $updated->status
        );

        // Internal verification must not publish the report.
        $this->assertFalse(
            PublicCaseSummary::query()
                ->where('reference', $report->reference)
                ->exists()
        );
    }

    public function test_admin_can_request_information_and_resume_review(): void
    {
        $admin = $this->createAdmin();

        $report = Report::factory()
            ->underReview()
            ->create();

        $service = app(AdminReportVerificationService::class);

        $service->transition(
            $report,
            $admin,
            ReportStatus::NeedsInfo,
            'Additional supporting information is required.'
        );

        $this->assertSame(
            ReportStatus::NeedsInfo,
            $report->fresh()->status
        );

        $service->transition(
            $report,
            $admin,
            ReportStatus::UnderReview,
            'Resuming the internal review process.'
        );

        $this->assertSame(
            ReportStatus::UnderReview,
            $report->fresh()->status
        );
    }

    public function test_citizen_cannot_make_review_decision(): void
    {
        $citizen = User::factory()->create();

        $report = Report::factory()
            ->submitted()
            ->create();

        $this->expectException(AuthorizationException::class);

        app(AdminReportVerificationService::class)->transition(
            $report,
            $citizen,
            ReportStatus::UnderReview,
            'Unauthorized review attempt by citizen.'
        );
    }

    public function test_private_draft_cannot_be_reviewed(): void
    {
        $admin = $this->createAdmin();

        $report = Report::factory()
            ->draft()
            ->create();

        $this->expectException(ValidationException::class);

        app(AdminReportVerificationService::class)->transition(
            $report,
            $admin,
            ReportStatus::UnderReview,
            'Trying to review a private draft report.'
        );
    }

    public function test_submitted_report_cannot_be_verified_directly(): void
    {
        $admin = $this->createAdmin();

        $report = Report::factory()
            ->submitted()
            ->create();

        $this->expectException(ValidationException::class);

        app(AdminReportVerificationService::class)->transition(
            $report,
            $admin,
            ReportStatus::Verified,
            'Trying to verify without starting a review.'
        );
    }

    public function test_review_reason_is_required(): void
    {
        $admin = $this->createAdmin();

        $report = Report::factory()
            ->submitted()
            ->create();

        $this->expectException(ValidationException::class);

        app(AdminReportVerificationService::class)->transition(
            $report,
            $admin,
            ReportStatus::UnderReview,
            ''
        );
    }
}
