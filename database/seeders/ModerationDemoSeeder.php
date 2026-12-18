<?php

namespace Database\Seeders;

use App\Enums\FlagReason;
use App\Enums\FlagReviewStatus;
use App\Enums\ModerationAction;
use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Enums\ModerationVisibility;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Enums\UserModerationActionType;
use App\Models\ModerationCase;
use App\Models\ModerationDecision;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Models\UserModerationAction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

/**
 * FICTIONAL demonstration fixtures for Fraud & Spam Moderation (Module 2, Feature 4).
 *
 * Safe to run multiple times without wiping existing data:
 *
 *   php artisan db:seed --class=ModerationDemoSeeder
 */
class ModerationDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $admin = User::query()->firstOrCreate(
            ['email' => 'trust-admin@example.test'],
            [
                'name' => 'Truth Uncovered Moderator',
                'password' => Hash::make('password'),
                'is_admin' => true,
            ]
        );
        if (! $admin->is_admin) {
            $admin->forceFill(['is_admin' => true, 'account_type' => 'admin'])->save();
        }

        $quickAdmin = User::query()->firstOrCreate(
            ['email' => 'admin@test'],
            [
                'name' => 'Truth Uncovered Admin',
                'password' => Hash::make('password'),
            ]
        );
        if (! $quickAdmin->is_admin || $quickAdmin->account_type !== 'admin') {
            $quickAdmin->forceFill(['is_admin' => true, 'account_type' => 'admin'])->save();
        }

        $offender = $this->seedCitizen('mod-offender@example.test', 'Test Citizen 004');
        $author = $this->seedCitizen('mod-author@example.test', 'Demo Civic Reporter');

        $flaggers = [];
        foreach (range(1, 5) as $index) {
            $flaggers[] = $this->seedCitizen("mod-flagger-{$index}@example.test", "Moderation Reviewer Citizen {$index}");
        }

        // 1. Report queued as pending_review with 5 flags across 3 reasons.
        $flaggedReport = $this->seedPublicReport(
            key: 'mod-demo-market-incident',
            author: $author,
            reference: 'TU-REP-2026-910101',
            title: 'Fictional market incident over irregular toll collection',
            category: ReportCategory::Extortion,
            visibility: ModerationVisibility::Visible
        );

        $queuedCase = ModerationCase::query()->firstOrCreate(
            ['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'tu-mod-case-market')->toString()],
            [
                'report_id' => $flaggedReport->id,
                'status' => ModerationStatus::PendingReview->value,
                'priority' => ModerationPriority::High->value,
                'eligible_flag_count' => 5,
                'threshold_at_creation' => 3,
                'active_lock_report_id' => $flaggedReport->id,
                'queued_at' => now()->subHours(2),
            ]
        );

        $reasons = [
            FlagReason::SuspectedFalseInformation,
            FlagReason::SuspectedFalseInformation,
            FlagReason::MisleadingInformation,
            FlagReason::MisleadingInformation,
            FlagReason::HarassmentOrAbuse,
        ];

        foreach ($flaggers as $idx => $flagger) {
            ReportFlag::query()->firstOrCreate(
                [
                    'report_id' => $flaggedReport->id,
                    'flagged_by_user_id' => $flagger->id,
                ],
                [
                    'moderation_case_id' => $queuedCase->id,
                    'reason' => $reasons[$idx]->value,
                    'additional_details' => "Fictional moderation review note #{$idx} submitted for CSE471 demo.",
                    'review_status' => FlagReviewStatus::Pending->value,
                    'active_lock_token' => ReportFlag::lockTokenFor($flaggedReport->id, $flagger->id),
                ]
            );
        }

        // 2. Urgent privacy/safety report queued from a single eligible flag.
        $urgentReport = $this->seedPublicReport(
            key: 'mod-demo-urgent-privacy',
            author: $author,
            reference: 'TU-REP-2026-910105',
            title: 'Fictional municipal complaint containing exposed personal contact data',
            category: ReportCategory::Harassment,
            visibility: ModerationVisibility::Visible
        );

        $urgentCase = ModerationCase::query()->firstOrCreate(
            ['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'tu-mod-case-urgent')->toString()],
            [
                'report_id' => $urgentReport->id,
                'status' => ModerationStatus::UnderReview->value,
                'priority' => ModerationPriority::Urgent->value,
                'eligible_flag_count' => 1,
                'threshold_at_creation' => 1,
                'assigned_admin_id' => $admin->id,
                'active_lock_report_id' => $urgentReport->id,
                'queued_at' => now()->subHour(),
                'reviewed_at' => now()->subMinutes(40),
            ]
        );

        ReportFlag::query()->firstOrCreate(
            [
                'report_id' => $urgentReport->id,
                'flagged_by_user_id' => $flaggers[0]->id,
            ],
            [
                'moderation_case_id' => $urgentCase->id,
                'reason' => FlagReason::ExposureOfPersonalInfo->value,
                'additional_details' => 'Fictional urgent report flagging unredacted private phone number.',
                'review_status' => FlagReviewStatus::Pending->value,
                'active_lock_token' => ReportFlag::lockTokenFor($urgentReport->id, $flaggers[0]->id),
            ]
        );

        // 3. Confirmed repeat offender with 3 historical resolved violations and 1 warning.
        foreach (range(1, 3) as $violationIndex) {
            $hiddenReport = $this->seedPublicReport(
                key: "mod-demo-offender-report-{$violationIndex}",
                author: $offender,
                reference: "TU-REP-2026-91020{$violationIndex}",
                title: "Fictional confirmed spam submission #{$violationIndex}",
                category: ReportCategory::Other,
                visibility: ModerationVisibility::Hidden,
                hiddenBy: $admin->id
            );

            $resolvedCase = ModerationCase::query()->firstOrCreate(
                ['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, "tu-mod-case-offender-{$violationIndex}")->toString()],
                [
                    'report_id' => $hiddenReport->id,
                    'status' => ModerationStatus::Resolved->value,
                    'priority' => ModerationPriority::High->value,
                    'eligible_flag_count' => 3,
                    'threshold_at_creation' => 3,
                    'assigned_admin_id' => $admin->id,
                    'active_lock_report_id' => null,
                    'queued_at' => now()->subDays(10 - $violationIndex),
                    'reviewed_at' => now()->subDays(10 - $violationIndex)->addHour(),
                    'resolved_at' => now()->subDays(10 - $violationIndex)->addHours(2),
                ]
            );

            ModerationDecision::query()->firstOrCreate(
                [
                    'moderation_case_id' => $resolvedCase->id,
                    'action' => ModerationAction::HideReport->value,
                ],
                [
                    'report_id' => $hiddenReport->id,
                    'administrator_id' => $admin->id,
                    'previous_visibility' => ModerationVisibility::Visible->value,
                    'new_visibility' => ModerationVisibility::Hidden->value,
                    'decision_reason' => "Confirmed policy violation #{$violationIndex}: repeated promotional spam content.",
                    'confirms_violation' => true,
                    'target_user_id' => $offender->id,
                    'violation_scope' => 'report_author',
                    'created_at' => now()->subDays(10 - $violationIndex)->addHours(2),
                ]
            );
        }

        if ($offender->moderationActions()->count() === 0) {
            UserModerationAction::create([
                'user_id' => $offender->id,
                'administrator_id' => $admin->id,
                'action_type' => UserModerationActionType::Warning->value,
                'reason' => 'Formal warning issued after repeated confirmed spam submissions during demo setup.',
                'starts_at' => now()->subDays(5),
            ]);
        }
    }

    private function seedCitizen(string $email, string $name): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make('password'),
                'is_admin' => false,
            ]
        );
    }

    private function seedPublicReport(
        string $key,
        User $author,
        string $reference,
        string $title,
        ReportCategory $category,
        ModerationVisibility $visibility,
        ?int $hiddenBy = null
    ): Report {
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, $key)->toString();

        $report = Report::query()->firstOrCreate(
            ['uuid' => $uuid],
            [
                'reference' => $reference,
                'user_id' => $author->id,
                'title' => $title,
                'category' => $category->value,
                'description' => 'Fictional public incident report seeded strictly for local Fraud & Spam Moderation verification.',
                'incident_date' => now()->subDays(12)->format('Y-m-d'),
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'upazila_or_location' => 'Dhanmondi',
                'status' => ReportStatus::Verified->value,
                'submitted_at' => now()->subDays(10),
                'moderation_visibility' => $visibility->value,
                'moderation_hidden_at' => $visibility === ModerationVisibility::Hidden ? now()->subDays(8) : null,
                'moderation_hidden_by' => $hiddenBy,
            ]
        );

        PublicCaseSummary::query()->firstOrCreate(
            ['reference' => $reference],
            [
                'title' => $title,
                'summary' => 'Fictional public incident summary available for moderation workflow demonstration.',
                'category' => $category->value,
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'incident_date' => now()->subDays(12)->format('Y-m-d'),
                'approval_status' => 'approved',
                'visibility' => 'published',
                'published_at' => now()->subDays(9),
            ]
        );

        return $report;
    }
}
