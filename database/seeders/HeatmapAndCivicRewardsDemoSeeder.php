<?php

namespace Database\Seeders;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\CivicContributionApproval;
use App\Models\CivicPointTransaction;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use App\Services\CivicRewards\BadgeEvaluationService;
use App\Services\CivicRewards\CivicPointService;
use App\Services\CivicRewards\EducationalArticleContributionBridge;
use App\Services\CivicRewards\LeaderboardService;
use App\Support\Bangladesh;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Isolated fictional demo seeder for Interactive Heatmap & Civic Rewards.
 * Run manually in local development only:
 * php artisan db:seed --class=HeatmapAndCivicRewardsDemoSeeder
 */
class HeatmapAndCivicRewardsDemoSeeder extends Seeder
{
    public function run(
        BadgeEvaluationService $badges,
        CivicPointService $civicPoints,
        LeaderboardService $leaderboard,
    ): void {
        $badges->ensureCatalogSeeded();

        $admin = User::query()->firstOrCreate(
            ['email' => 'civic-demo-admin@example.test'],
            [
                'name' => 'Civic Demo Moderator (Fictional)',
                'password' => Hash::make('password'),
                'is_admin' => true,
            ]
        );
        if (! $admin->is_admin) {
            $admin->forceFill(['is_admin' => true])->save();
        }

        $this->seedPublicHeatmapCases();
        $this->seedCivicContributors($admin, $civicPoints, $leaderboard);

        $this->command?->info('Fictional Heatmap & Civic Rewards demo data seeded (@example.test accounts, local dev only).');
    }

    private function seedPublicHeatmapCases(): void
    {
        $categories = ReportCategory::values();

        // Populate publishable district clusters (>= 5 reports per district) across all 8 divisions
        // so the interactive Bangladesh heatmap renders realistic regional hotspots cleanly.
        $clusterTargets = [
            ['Dhaka', 'Dhaka', ['Bribery' => 14, 'Corruption' => 10, 'Extortion' => 8, 'Land Grabbing' => 6]],
            ['Dhaka', 'Gazipur', ['Harassment' => 9, 'Bribery' => 7, 'Hazard' => 5]],
            ['Dhaka', 'Narayanganj', ['Extortion' => 8, 'Corruption' => 6]],
            ['Dhaka', 'Tangail', ['Land Grabbing' => 7, 'Bribery' => 5]],
            ['Chattogram', 'Chattogram', ['Bribery' => 12, 'Extortion' => 10, 'Hazard' => 7, 'Corruption' => 6]],
            ['Chattogram', 'Cumilla', ['Corruption' => 8, 'Harassment' => 6]],
            ['Chattogram', "Cox's Bazar", ['Land Grabbing' => 7, 'Bribery' => 5]],
            ['Rajshahi', 'Rajshahi', ['Corruption' => 9, 'Bribery' => 7]],
            ['Rajshahi', 'Bogura', ['Extortion' => 6, 'Hazard' => 5]],
            ['Khulna', 'Khulna', ['Hazard' => 8, 'Corruption' => 7]],
            ['Khulna', 'Jashore', ['Bribery' => 6, 'Land Grabbing' => 5]],
            ['Sylhet', 'Sylhet', ['Bribery' => 9, 'Harassment' => 7, 'Corruption' => 6]],
            ['Rangpur', 'Rangpur', ['Corruption' => 7, 'Hazard' => 5]],
            ['Rangpur', 'Dinajpur', ['Land Grabbing' => 6, 'Extortion' => 5]],
            ['Barishal', 'Barishal', ['Hazard' => 7, 'Bribery' => 5]],
            ['Barishal', null, ['Other' => 6]],
            ['Mymensingh', 'Mymensingh', ['Bribery' => 8, 'Harassment' => 6]],
            ['Mymensingh', 'Jamalpur', ['Corruption' => 6, 'Land Grabbing' => 5]],
        ];

        $sequence = 1;
        foreach ($clusterTargets as [$division, $district, $catCounts]) {
            foreach ($catCounts as $category => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $reference = sprintf('TU-DEMO-MAP-%04d', $sequence);

                    PublicCaseSummary::query()->updateOrCreate(
                        ['reference' => $reference],
                        [
                            'title' => sprintf('Fictional %s %s Report #%d', $district ?? $division, $category, $sequence),
                            'summary' => 'Sanitized fictional public case summary generated for local heatmap demonstration.',
                            'category' => $category,
                            'division' => $division,
                            'district' => $district,
                            'institution_name' => sprintf('Fictional %s Public Office', $district ?? $division),
                            'incident_date' => now()->subDays(($sequence * 3) % 180)->format('Y-m-d'),
                            'approval_status' => 'approved',
                            'visibility' => 'published',
                            'published_at' => now()->subDays(1),
                        ]
                    );
                    $sequence++;
                }
            }
        }

        // Hidden / pending examples that must NEVER appear in the public heatmap.
        foreach ([
            ['TU-DEMO-MAP-HID-01', 'pending', 'hidden'],
            ['TU-DEMO-MAP-HID-02', 'approved', 'hidden'],
            ['TU-DEMO-MAP-FUT-03', 'approved', 'published'],
        ] as [$ref, $approval, $visibility]) {
            PublicCaseSummary::query()->updateOrCreate(
                ['reference' => $ref],
                [
                    'title' => 'Fictional Non-Public Case Summary',
                    'summary' => 'Excluded from public heatmap output.',
                    'category' => ReportCategory::Bribery->value,
                    'division' => 'Dhaka',
                    'district' => 'Dhaka',
                    'incident_date' => now()->subDays(5)->format('Y-m-d'),
                    'approval_status' => $approval,
                    'visibility' => $visibility,
                    'published_at' => $ref === 'TU-DEMO-MAP-FUT-03' ? now()->addDays(2) : null,
                ]
            );
        }
    }

    private function seedCivicContributors(
        User $admin,
        CivicPointService $civicPoints,
        LeaderboardService $leaderboard,
    ): void {
        $profiles = [
            ['Nadia Rahman (Fictional)', 'civic-demo-nadia@example.test', true, 'Dhaka Civic Watch', 4, 2, true],
            ['Tanvir Hasan (Fictional)', 'civic-demo-tanvir@example.test', true, 'Chattogram Integrity', 3, 1, false],
            ['Farhana Akter (Fictional)', 'civic-demo-farhana@example.test', true, 'Rajshahi Voice', 3, 1, false],
            ['Kamrul Islam (Fictional)', 'civic-demo-kamrul@example.test', true, 'Khulna Observer', 2, 1, false],
            ['Sabina Yasmin (Fictional)', 'civic-demo-sabina@example.test', true, 'Sylhet Helper', 3, 0, false],
            ['Mahmudul Haque (Fictional)', 'civic-demo-mahmud@example.test', false, null, 4, 1, false],
            ['Tania Sultana (Fictional)', 'civic-demo-tania@example.test', false, null, 2, 0, false],
            ['Rafiqul Alam (Fictional)', 'civic-demo-rafiq@example.test', true, 'Rangpur Monitor', 1, 1, false],
            ['Sharmin Nahar (Fictional)', 'civic-demo-sharmin@example.test', true, 'Barishal Citizen', 2, 0, false],
            ['Imran Hossain (Fictional)', 'civic-demo-imran@example.test', true, 'Mymensingh Contributor', 1, 0, false],
            ['Mehedi Karim (Fictional)', 'civic-demo-mehedi@example.test', true, 'Gazipur Reformer', 1, 0, false],
            ['Rumana Chowdhury (Fictional)', 'civic-demo-rumana@example.test', false, null, 1, 0, false],
            ['Jubayer Ahmed (Fictional)', 'civic-demo-jubayer@example.test', true, 'Comilla Civic Aid', 5, 2, false],
            ['Tasnim Tabassum (Fictional)', 'civic-demo-tasnim@example.test', true, 'Narayanganj Watch', 3, 2, false],
            ['Ashfaqur Nabi (Fictional)', 'civic-demo-ashfaq@example.test', false, null, 0, 1, false],
            ['Citizen Demo Account (Fictional)', 'citizen-demo@example.test', false, null, 2, 1, false],
        ];

        $sharedReport = Report::query()->firstOrCreate(
            ['reference' => 'TU-REP-2026-990001'],
            [
                'uuid' => (string) Str::uuid(),
                'user_id' => $admin->getKey(),
                'title' => 'Fictional Municipal Drain Repair Follow-Up Case',
                'category' => ReportCategory::Hazard->value,
                'description' => 'Fictional sample report used as anchor for follow-up moderation and civic rewards.',
                'incident_date' => now()->subDays(20)->format('Y-m-d'),
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'status' => ReportStatus::UnderReview->value,
                'submitted_at' => now()->subDays(18),
            ]
        );

        foreach ($profiles as $idx => [$name, $email, $isPublic, $displayName, $followUpCount, $articleCount, $includeReversal]) {
            $citizen = User::query()->firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'is_admin' => false,
                ]
            );

            for ($f = 1; $f <= $followUpCount; $f++) {
                $idempotencyKey = sprintf('demo-fu-%d-%d', $idx + 1, $f);
                $followUp = ReportFollowUp::query()->firstOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'uuid' => (string) Str::uuid(),
                        'report_id' => $sharedReport->getKey(),
                        'user_id' => $citizen->getKey(),
                        'content' => sprintf('Fictional civic follow-up update #%d with verified timeline details.', $f),
                        'submitted_at' => now()->subDays(15 - $f),
                        'approval_status' => 'pending',
                    ]
                );

                if ($followUp->approval_status === 'pending') {
                    $civicPoints->approveAndAwardFollowUp(
                        followUp: $followUp,
                        admin: $admin,
                        reason: 'Fictional demo approval of helpful follow-up context.',
                    );
                }
            }

            if ($includeReversal) {
                $revFu = ReportFollowUp::query()->firstOrCreate(
                    ['idempotency_key' => sprintf('demo-fu-rev-%d', $idx + 1)],
                    [
                        'uuid' => (string) Str::uuid(),
                        'report_id' => $sharedReport->getKey(),
                        'user_id' => $citizen->getKey(),
                        'content' => 'Fictional duplicate follow-up later invalidated in moderation review.',
                        'submitted_at' => now()->subDays(8),
                        'approval_status' => 'pending',
                    ]
                );
                if ($revFu->approval_status === 'pending') {
                    $civicPoints->approveAndAwardFollowUp($revFu, $admin, 'Initial approval before duplicate check.');
                    $civicPoints->invalidateFollowUp($revFu->fresh(), $admin, 'Reversed in demo seed to demonstrate immutable reversal log.');
                }
            }

            for ($a = 1; $a <= $articleCount; $a++) {
                $articleRef = sprintf('demo-article-%d-%d', $idx + 1, $a);
                $alreadyApproved = CivicContributionApproval::query()
                    ->where('contribution_type', 'approved_article')
                    ->where('contribution_reference', $articleRef)
                    ->exists();

                if (! $alreadyApproved) {
                    $civicPoints->awardApprovedContribution(
                        new EducationalArticleContributionBridge(
                            authorUserId: $citizen->getKey(),
                            articleUuid: $articleRef,
                            isApprovedAndPublished: true,
                            approvedByAdminId: $admin->getKey(),
                            reason: 'Simulated Educational Articles contract integration for demo seeding.',
                        ),
                        admin: $admin,
                    );
                }
            }

            // Leave one pending follow-up on citizen-demo@example.test so admin queue is non-empty.
            if ($email === 'citizen-demo@example.test') {
                ReportFollowUp::query()->firstOrCreate(
                    ['idempotency_key' => 'demo-fu-pending-citizen-demo'],
                    [
                        'uuid' => (string) Str::uuid(),
                        'report_id' => $sharedReport->getKey(),
                        'user_id' => $citizen->getKey(),
                        'content' => 'Fictional pending citizen follow-up awaiting administrator review in the moderation queue.',
                        'submitted_at' => now()->subDay(),
                        'approval_status' => 'pending',
                    ]
                );
            }

            if ($isPublic && $displayName !== null) {
                $leaderboard->updatePreference($citizen, true, $displayName);
            }
        }

        // One positive admin adjustment demo if none exists for citizen-demo@example.test.
        $demoUser = User::query()->where('email', 'citizen-demo@example.test')->first();
        if ($demoUser !== null && ! CivicPointTransaction::query()->where('user_id', $demoUser->getKey())->where('transaction_type', 'adjustment')->exists()) {
            $civicPoints->adminAdjustment($demoUser, 5, $admin, 'Demo starter civic recognition adjustment (+5 points).');
        }
    }
}
