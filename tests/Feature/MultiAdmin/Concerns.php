<?php

namespace Tests\Feature\MultiAdmin;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminReportVerificationService;
use App\Services\MultiAdmin\OrganizationAssignmentService;
use Illuminate\Support\Facades\Http;

trait Concerns
{
    protected function setUpMultiAdmin(): void
    {
        // Automated tests must never reach a real provider.
        Http::preventStrayRequests();
    }

    protected function admin(string $name = 'Fictional Admin'): User
    {
        return User::factory()->admin()->create(['name' => $name]);
    }

    protected function citizen(): User
    {
        return User::factory()->create(['email' => 'citizen-'.uniqid().'@example.test']);
    }

    protected function reportFor(User $citizen, ReportStatus $status = ReportStatus::UnderReview): Report
    {
        return Report::factory()->underReview()->create(['user_id' => $citizen->id, 'status' => $status]);
    }

    protected function revision(Report $report): string
    {
        return app(AdminReportVerificationService::class)->revision($report->fresh());
    }

    protected function assignmentRevision(Report $report): string
    {
        return app(OrganizationAssignmentService::class)->revision($report->fresh());
    }
}
