<?php

namespace Database\Seeders;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\EmailNotification;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ReportReviewDecision;
use App\Models\User;
use App\Services\AdminReportLifecycleService;
use App\Services\AdminReportVerificationService;
use App\Services\MultiAdmin\EvidenceRequestService;
use App\Services\MultiAdmin\OrganizationAssignmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * FICTIONAL demo data for Multi-Admin Verification, Organization Assignment and
 * Brevo notifications. Run ONLY against a separate demo/test database:
 *
 *   php artisan db:seed --class=MultiAdminDemoSeeder
 *
 * Never runs in production. Brevo sending is forced off while seeding, and all
 * email addresses use the reserved example.test domain, so nothing is sent.
 * Safe to run twice (records are matched by demo reference / email).
 */
class MultiAdminDemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const ADMINS = [
        ['Demo Admin Ayesha (Fictional)', 'admin-ayesha@example.test'],
        ['Demo Admin Rahim (Fictional)', 'admin-rahim@example.test'],
        ['Demo Admin Nusrat (Fictional)', 'admin-nusrat@example.test'],
    ];

    public const CITIZENS = [
        ['Demo Citizen One (Fictional)', 'demo-citizen-1@example.test'],
        ['Demo Citizen Two (Fictional)', 'demo-citizen-2@example.test'],
        ['Demo Citizen Three (Fictional)', 'demo-citizen-3@example.test'],
    ];

    public const ORGANIZATIONS = [
        ['Fictional City Works Department', 'কাল্পনিক নগর পূর্ত বিভাগ', 'local_government', 'Dhaka', 'Dhaka'],
        ['Fictional District Water Service Authority', 'কাল্পনিক জেলা পানি সেবা কর্তৃপক্ষ', 'utility', 'Khulna', 'Khulna'],
        ['Fictional Public Service Integrity Office', 'কাল্পনিক জনসেবা সততা দপ্তর', 'regulator', 'Chattogram', 'Chattogram'],
        ['Fictional Road Safety Directorate', 'কাল্পনিক সড়ক নিরাপত্তা অধিদপ্তর', 'government', 'Rajshahi', 'Rajshahi'],
        ['Fictional Archived Utility Board (Inactive)', 'কাল্পনিক পুরোনো ইউটিলিটি বোর্ড (নিষ্ক্রিয়)', 'utility', 'Sylhet', 'Sylhet'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('MultiAdminDemoSeeder refuses to run in production.');

            return;
        }
        // Never contact Brevo while seeding.
        config(['services.brevo.enabled' => false]);

        $admins = collect(self::ADMINS)->map(fn ($admin) => $this->user($admin[0], $admin[1], true))->values();
        $citizens = collect(self::CITIZENS)->map(fn ($citizen) => $this->user($citizen[0], $citizen[1], false))->values();

        $organizations = collect(self::ORGANIZATIONS)->map(function (array $row, int $index) use ($admins) {
            $organization = Organization::query()->firstOrNew(['name' => $row[0]]);
            if (! $organization->exists) {
                $organization->fill([
                    'name_bn' => $row[1], 'type' => $row[2], 'division' => $row[3], 'district' => $row[4],
                    'description' => 'Fictional organization for demonstration only. Not a real authority or partner.',
                    'contact_email' => 'org-desk-'.($index + 1).'@example.test',
                    'is_active' => $index !== 4,
                ]);
                $organization->created_by = $admins[0]->id;
                $organization->save();
            }

            return $organization;
        });

        $verify = app(AdminReportVerificationService::class);
        $lifecycle = app(AdminReportLifecycleService::class);
        $requests = app(EvidenceRequestService::class);
        $assignments = app(OrganizationAssignmentService::class);
        [$a, $b, $c] = [$admins[0], $admins[1], $admins[2]];

        $step = function (Report $report, User $admin, ReportStatus $to, string $note) use ($verify, $lifecycle): void {
            $service = in_array($to, [ReportStatus::ActionTaken, ReportStatus::Closed], true) ? $lifecycle : $verify;
            $service->transition($report, $admin, $to, $note, $service->revision($report->fresh()));
            $report->refresh();
        };

        $scenarios = [
            ['910001', 'Fictional broken footpath slab near a school gate', ReportCategory::Hazard, 0, 'Dhaka', 'Dhaka', []],
            ['910002', 'Fictional unofficial fee requested at a service counter', ReportCategory::Bribery, 1, 'Chattogram', 'Chattogram', ['review']],
            ['910003', 'Fictional streetlights not working for two weeks', ReportCategory::Hazard, 2, 'Rajshahi', 'Rajshahi', ['review', 'request']],
            ['910004', 'Fictional delayed water connection application', ReportCategory::Bribery, 0, 'Khulna', 'Khulna', ['review', 'request', 'respond']],
            ['910005', 'Fictional open drain beside a bus stop', ReportCategory::Hazard, 1, 'Dhaka', 'Dhaka', ['review', 'verify']],
            ['910006', 'Fictional queue mismanagement at a permit office', ReportCategory::Bribery, 2, 'Sylhet', 'Sylhet', ['review', 'verify', 'assign']],
            ['910007', 'Fictional damaged road divider on a highway', ReportCategory::Hazard, 0, 'Rajshahi', 'Rajshahi', ['review', 'verify', 'assign', 'action', 'reassign']],
            ['910008', 'Fictional duplicate complaint about a market drain', ReportCategory::Hazard, 1, 'Dhaka', 'Dhaka', ['review', 'reject']],
            ['910009', 'Fictional community tap restored after complaint', ReportCategory::Hazard, 2, 'Khulna', 'Khulna', ['review', 'verify', 'assign', 'action', 'complete', 'close']],
        ];

        foreach ($scenarios as [$suffix, $title, $category, $citizenIndex, $division, $district, $steps]) {
            $reference = 'TU-REP-2026-'.$suffix;
            if (Report::withTrashed()->where('reference', $reference)->exists()) {
                continue;
            }
            $citizen = $citizens[$citizenIndex];
            $report = new Report([
                'title' => $title,
                'category' => $category->value,
                'description' => 'FICTIONAL DEMO REPORT. This text describes an imaginary situation for testing the multi-admin workflow. It names no real person or organization.',
                'incident_date' => now()->subDays(20)->toDateString(),
                'incident_time' => '10:30',
                'division' => $division,
                'district' => $district,
                'upazila_or_location' => 'Fictional area',
                'institution_name' => 'Example Local Office (Fictional)',
                'identity_preference' => IdentityDisplayMode::Anonymous->value,
            ]);
            $report->forceFill([
                'user_id' => $citizen->id, 'status' => ReportStatus::Submitted, 'reference' => $reference, 'submitted_at' => now()->subDays(15),
            ])->save();
            $report->statusHistories()->create(['changed_by' => $citizen->id, 'from_status' => ReportStatus::Draft, 'to_status' => ReportStatus::Submitted, 'note' => 'Fictional report submitted.', 'created_at' => now()->subDays(15)]);

            foreach ($steps as $action) {
                match ($action) {
                    'review' => $step($report, $a, ReportStatus::UnderReview, 'Starting the fictional review.'),
                    'request' => $requests->create($report->fresh(), $b, 'Supporting photograph needed', 'Please provide any available photograph or receipt related to this fictional incident.', 'Fictional internal note for demo.', now()->addDays(7)->toDateString(), $verify->revision($report->fresh())),
                    'respond' => $requests->respond($report->evidenceRequests()->first(), $citizen, 'Fictional response: I have described the location in more detail.', 1),
                    'verify' => $step($report, $b, ReportStatus::Verified, 'Fictional evidence is consistent; report verified internally.'),
                    'reject' => (function () use ($step, $report, $c): void {
                        $step($report, $c, ReportStatus::Rejected, 'We could not verify this report because a matching report was already reviewed.');
                        ReportReviewDecision::create(['report_id' => $report->id, 'status_history_id' => $report->statusHistories()->max('id'), 'admin_id' => $c->id, 'decision' => 'rejected', 'rejection_category' => 'duplicate_report', 'internal_note' => 'Fictional duplicate of demo report 910005.', 'created_at' => now()]);
                    })(),
                    'assign' => $assignments->assign($report->fresh(), $a, $organizations[$citizenIndex % 4], 'Fictional: this authority is responsible for the area.', 'Fictional instructions for follow-up.', 'Your case has been referred for follow-up (fictional).', $assignments->revision($report->fresh())),
                    'action' => $step($report, $b, ReportStatus::ActionTaken, 'Fictional corrective action has been recorded.'),
                    'reassign' => $assignments->reassign($report->fresh()->activeAssignment, $c, $organizations[3], 'Fictional: responsibility moved to the road safety directorate.', null, 'Your case was moved to another responsible organization (fictional).', $assignments->revision($report->fresh())),
                    'complete' => $assignments->recordProgress($report->fresh()->activeAssignment, $b, 'completed', 'Fictional: the community tap was repaired and is working.', true, $assignments->revision($report->fresh())),
                    'close' => $step($report, $c, ReportStatus::Closed, 'Fictional case closed after documented outcome.'),
                };
                $report->refresh();
            }
        }

        // Mark the seeded delivery records as demo, and show the non-success states for the email log.
        EmailNotification::query()->whereHas('report', fn ($q) => $q->where('reference', 'like', 'TU-REP-2026-9100%'))->update(['is_demo' => true]);
        $sample = EmailNotification::query()->where('is_demo', true)->orderBy('id')->take(3)->get();
        foreach ($sample as $index => $notification) {
            $notification->forceFill(match ($index) {
                0 => ['status' => EmailNotification::ACCEPTED, 'provider_message_id' => 'demo-message-not-sent', 'attempts' => 1, 'last_http_status' => 201, 'accepted_at' => now(), 'skip_reason' => null],
                1 => ['status' => EmailNotification::FAILED, 'attempts' => 1, 'last_http_status' => 401, 'last_error_code' => 'unauthorized', 'failed_at' => now(), 'skip_reason' => null],
                default => ['status' => EmailNotification::DELIVERY_UNKNOWN, 'attempts' => 1, 'last_error_code' => 'timeout', 'skip_reason' => null],
            })->save();
        }

        $this->command?->info('Fictional multi-admin demo data ready. Admins: '.implode(', ', array_column(self::ADMINS, 1)).' / password: '.self::PASSWORD);
        $this->command?->warn('Demo email records are simulated (is_demo). No email was sent.');
    }

    private function user(string $name, string $email, bool $admin): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make(self::PASSWORD)]);
        $user->forceFill(['is_admin' => $admin, 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        return $user;
    }
}
