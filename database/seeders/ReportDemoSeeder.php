<?php

namespace Database\Seeders;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\Institution;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

/**
 * FICTIONAL demonstration data for the Report Making feature (Module 1, Member-4).
 *
 * Safe to run multiple times: records are matched by deterministic UUIDs.
 *
 *   php artisan db:seed --class=ReportDemoSeeder
 */
class ReportDemoSeeder extends Seeder
{
    public const CITIZEN_EMAIL = 'citizen-demo@example.test';

    public const PEER_EMAIL = 'citizen-peer@example.test';

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $citizen = $this->seedCitizen(self::CITIZEN_EMAIL, 'Sarika Demo Citizen');
        $this->seedCitizen(self::PEER_EMAIL, 'Peer Demo Citizen');

        $institution = Institution::query()->active()->first();

        $samples = [
            [
                'key' => 'draft-road-drainage',
                'attributes' => [
                    'title' => 'Fictional Uncovered Storm Drain Near Market Road',
                    'category' => ReportCategory::Hazard->value,
                    'description' => 'Fictional draft report describing a broken pedestrian drain cover near a busy intersection requiring municipal maintenance.',
                    'incident_date' => now()->subDays(3)->format('Y-m-d'),
                    'incident_time' => '09:45',
                    'division' => 'Dhaka',
                    'district' => 'Dhaka',
                    'upazila_or_location' => 'Mohakhali Bus Terminal Vicinity',
                    'institution_id' => $institution?->id,
                    'institution_name' => $institution?->name ?? 'Example Municipal Office (Fictional)',
                    'identity_preference' => IdentityDisplayMode::Anonymous->value,
                    'status' => ReportStatus::Draft->value,
                    'reference' => null,
                    'submitted_at' => null,
                ],
                'history' => [
                    [null, ReportStatus::Draft, 'Private draft saved (fictional sample).'],
                ],
            ],
            [
                'key' => 'submitted-bribery-desk',
                'attributes' => [
                    'title' => 'Fictional Irregular Fee Demand at Permit Counter',
                    'category' => ReportCategory::Bribery->value,
                    'description' => 'Fictional submitted report documenting an unauthorized cash demand beyond the posted government fee schedule at a local service counter.',
                    'incident_date' => now()->subDays(7)->format('Y-m-d'),
                    'incident_time' => '11:20',
                    'division' => 'Chattogram',
                    'district' => 'Chattogram',
                    'upazila_or_location' => 'Agrabad Service Zone',
                    'institution_id' => $institution?->id,
                    'institution_name' => $institution?->name ?? 'Example Service Office (Fictional)',
                    'identity_preference' => IdentityDisplayMode::Pseudonymous->value,
                    'status' => ReportStatus::Submitted->value,
                    'reference' => 'TU-REP-2026-000001',
                    'submitted_at' => now()->subDays(5),
                ],
                'history' => [
                    [null, ReportStatus::Draft, 'Draft created by citizen.'],
                    [ReportStatus::Draft, ReportStatus::Submitted, 'Report finalized and assigned reference TU-REP-2026-000001.'],
                ],
            ],
            [
                'key' => 'under-review-land',
                'attributes' => [
                    'title' => 'Fictional Boundary Encroachment on Public Canal Bank',
                    'category' => ReportCategory::LandGrabbing->value,
                    'description' => 'Fictional report under initial reviewer screening regarding unauthorized fencing along a public drainage canal.',
                    'incident_date' => now()->subDays(12)->format('Y-m-d'),
                    'incident_time' => '15:10',
                    'division' => 'Rajshahi',
                    'district' => 'Rajshahi',
                    'upazila_or_location' => 'Boalia Canal Corridor',
                    'institution_id' => null,
                    'institution_name' => 'Example Land Registry Desk (Fictional)',
                    'identity_preference' => IdentityDisplayMode::VerifiedCitizen->value,
                    'status' => ReportStatus::UnderReview->value,
                    'reference' => 'TU-REP-2026-000002',
                    'submitted_at' => now()->subDays(10),
                ],
                'history' => [
                    [null, ReportStatus::Draft, 'Draft created by citizen.'],
                    [ReportStatus::Draft, ReportStatus::Submitted, 'Report finalized and submitted for review.'],
                    [ReportStatus::Submitted, ReportStatus::UnderReview, 'Assigned to private screening queue (fictional sample).'],
                ],
            ],
        ];

        foreach ($samples as $sample) {
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'truth-uncovered/reports/demo/'.$sample['key'])->toString();

            $report = Report::withTrashed()->firstOrNew(['uuid' => $uuid]);
            $report->forceFill([
                ...$sample['attributes'],
                'uuid' => $uuid,
                'user_id' => $citizen->id,
                'deleted_at' => null,
            ])->save();

            $report->statusHistories()->delete();

            foreach ($sample['history'] as $offset => [$from, $to, $note]) {
                ReportStatusHistory::create([
                    'report_id' => $report->id,
                    'changed_by' => $citizen->id,
                    'from_status' => $from?->value,
                    'to_status' => $to->value,
                    'note' => $note,
                    'created_at' => now()->subDays(10 - $offset),
                ]);
            }
        }

        $this->command?->info(
            'Report demo data seeded. Citizen login: '.self::CITIZEN_EMAIL.' / password (local only).'
        );
    }

    private function seedCitizen(string $email, string $name): User
    {
        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => $user->exists ? $user->password : Hash::make('password'),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        return $user;
    }
}
