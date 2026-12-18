<?php

namespace Tests\Feature\MultiAdmin;

use App\Models\EmailNotification;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportOrganizationAssignment;
use App\Models\User;
use Database\Seeders\MultiAdminDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MultiAdminDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_fictional_states_without_sending_and_is_idempotent(): void
    {
        Http::preventStrayRequests();
        config(['services.brevo.enabled' => true, 'services.brevo.key' => 'test', 'services.brevo.sender_email' => 'x@example.test']);

        $this->seed(MultiAdminDemoSeeder::class);
        $this->seed(MultiAdminDemoSeeder::class);

        $this->assertSame(3, User::query()->where('is_admin', true)->where('email', 'like', '%@example.test')->count());
        $this->assertSame(9, Report::query()->where('reference', 'like', 'TU-REP-2026-9100%')->count());
        $this->assertSame(5, Organization::query()->count());
        $statuses = Report::query()->pluck('status')->map->value->unique()->sort()->values()->all();
        $this->assertEqualsCanonicalizing(['action_taken', 'closed', 'needs_info', 'rejected', 'submitted', 'under_review', 'verified'], $statuses);
        $this->assertTrue(ReportOrganizationAssignment::query()->where('status', 'reassigned')->exists());
        $this->assertTrue(EmailNotification::query()->where('is_demo', true)->exists());
        $this->assertFalse(EmailNotification::query()->where('is_demo', false)->exists());
        $this->assertFalse(User::query()->where('email', 'not like', '%@example.test')->exists());
    }
}
