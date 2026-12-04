<?php

namespace Database\Seeders;

use App\Enums\InstitutionCategory as Cat;
use App\Models\Institution;
use App\Models\User;
use App\Models\VerifiedCaseOutcome;
use App\Services\Trust\TrustScoreRecalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

/**
 * FICTIONAL demonstration data for the Community Trust Score Engine.
 *
 * Every institution name is imaginary and every case outcome is synthetic.
 * Nothing here describes a real organisation or a real allegation.
 *
 * Safe to run more than once: institutions are matched by a fixed UUID,
 * and their synthetic outcomes are replaced, not duplicated.
 *
 *   php artisan db:seed --class=TrustDemoSeeder
 */
class TrustDemoSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'trust-admin@example.test';

    public function run(TrustScoreRecalculator $recalculator): void
    {
        $this->seedAdmin();

        foreach ($this->institutions() as $key => $spec) {
            $institution = Institution::updateOrCreate(
                ['uuid' => self::institutionUuid($key)],
                $spec['attributes']
            );

            // Seed quietly, then recalculate once per institution.
            VerifiedCaseOutcome::withoutEvents(function () use ($institution, $key, $spec) {
                $institution->caseOutcomes()->delete();

                foreach ($spec['cases'] as $i => $case) {
                    [$caseKey, $state, $outcome, $date, $days] = $case;

                    VerifiedCaseOutcome::create([
                        'case_uuid' => self::caseUuid($key, $caseKey ?? (string) $i),
                        'institution_id' => $institution->id,
                        'verification_state' => $state,
                        'outcome' => $outcome,
                        'effective_date' => $date,
                        'response_days' => $days,
                        'review_note' => 'Synthetic demo fixture — not a real case.',
                        'is_synthetic' => true,
                    ]);
                }
            });

            $recalculator->recalculate($institution, 'seeder');
        }

        $this->command?->info('Trust demo data seeded. Admin login: '.self::ADMIN_EMAIL.' / password (local only).');
    }

    public static function institutionUuid(string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'truth-uncovered/trust/institution/'.$key)->toString();
    }

    public static function caseUuid(string $institutionKey, string $caseKey): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "truth-uncovered/trust/case/{$institutionKey}/{$caseKey}")->toString();
    }

    /**
     * Local demo admin. Never created in production.
     */
    private function seedAdmin(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $admin = User::firstOrNew(['email' => self::ADMIN_EMAIL]);
        $admin->forceFill([
            'name' => 'Trust Demo Admin',
            'password' => $admin->exists ? $admin->password : Hash::make('password'),
            'is_admin' => true,
        ])->save();
    }

    /**
     * Case rows: [case key (null = unique), verification state, outcome, effective date, response days]
     */
    private function institutions(): array
    {
        $V = 'verified';

        return [

            // 1. Plenty of verified data, mostly good outcomes → published score.
            'riverbend-land' => [
                'attributes' => [
                    'name' => 'Riverbend Upazila Land Office (Fictional)',
                    'category' => Cat::LandOffice,
                    'division' => 'Dhaka', 'district' => 'Gazipur',
                    'description' => 'Imaginary land records office used to demonstrate a well-documented institution.',
                    'is_active' => true,
                ],
                'cases' => [
                    [null, $V, 'resolved', '2026-02-03', 4],
                    [null, $V, 'resolved', '2026-03-11', 6],
                    [null, $V, 'resolved', '2026-04-19', 10],
                    [null, $V, 'resolved', '2026-05-22', null],
                    [null, $V, 'resolved', '2026-06-30', 3],
                    [null, $V, 'partially_resolved', '2026-07-14', 21],
                    [null, $V, 'partially_resolved', '2026-08-02', null],
                    [null, $V, 'unresolved', '2026-09-09', 45],
                ],
            ],

            // 2. Enough data, weaker outcomes and slow responses → lower published score.
            'greenfield-health' => [
                'attributes' => [
                    'name' => 'Greenfield Community Health Centre (Fictional)',
                    'category' => Cat::Health,
                    'division' => 'Chattogram', 'district' => 'Cumilla',
                    'description' => 'Imaginary health centre used to demonstrate a lower score.',
                    'is_active' => true,
                ],
                'cases' => [
                    [null, $V, 'resolved', '2026-01-15', 12],
                    [null, $V, 'partially_resolved', '2026-02-20', 30],
                    [null, $V, 'partially_resolved', '2026-04-02', 41],
                    [null, $V, 'unresolved', '2026-05-18', 60],
                    [null, $V, 'unresolved', '2026-07-07', 75],
                    [null, $V, 'unresolved', '2026-08-25', null],
                ],
            ],

            // 3. Strong record → highest published score.
            'riverside-up' => [
                'attributes' => [
                    'name' => 'Riverside Union Parishad Office (Fictional)',
                    'category' => Cat::LocalGovernment,
                    'division' => 'Khulna', 'district' => 'Satkhira',
                    'description' => 'Imaginary union office used to demonstrate a high score.',
                    'is_active' => true,
                ],
                'cases' => [
                    [null, $V, 'resolved', '2026-01-08', 2],
                    [null, $V, 'resolved', '2026-02-12', 5],
                    [null, $V, 'resolved', '2026-03-19', 7],
                    [null, $V, 'resolved', '2026-05-05', 3],
                    [null, $V, 'resolved', '2026-06-21', 9],
                    [null, $V, 'resolved', '2026-08-13', 6],
                    [null, $V, 'partially_resolved', '2026-10-01', 14],
                ],
            ],

            // 4. Only 3 eligible cases → "Insufficient Data" (below minimum of 5).
            'lakeside-municipal' => [
                'attributes' => [
                    'name' => 'Lakeside Municipal Service Desk (Fictional)',
                    'category' => Cat::PublicService,
                    'division' => 'Rajshahi', 'district' => 'Bogura',
                    'description' => 'Imaginary service desk with too little verified data to publish a score.',
                    'is_active' => true,
                ],
                'cases' => [
                    [null, $V, 'resolved', '2026-03-03', 5],
                    [null, $V, 'resolved', '2026-05-27', 8],
                    [null, $V, 'resolved', '2026-09-14', null],
                ],
            ],

            // 5. Many complaints, none verified → "No verified data". Must NOT be penalised.
            'hilltop-school' => [
                'attributes' => [
                    'name' => 'Hilltop Model School (Fictional)',
                    'category' => Cat::Education,
                    'division' => 'Sylhet', 'district' => 'Sylhet',
                    'description' => 'Imaginary school with complaints that were never verified.',
                    'is_active' => true,
                ],
                'cases' => [
                    [null, 'unverified', 'pending', '2026-04-01', null],
                    [null, 'unverified', 'pending', '2026-04-09', null],
                    [null, 'under_investigation', 'pending', '2026-05-15', null],
                    [null, 'public_summary_approved', 'pending', '2026-06-02', null],
                    [null, 'disputed', 'pending', '2026-07-20', null],
                    [null, 'ineligible', 'pending', '2026-08-11', null],
                ],
            ],

            // 6. Duplicate fixtures: case "dup-a" appears 3 times, "dup-b" twice.
            //    Each counts once → 5 eligible cases, not 8. One disputed case is ignored.
            'northern-power' => [
                'attributes' => [
                    'name' => 'Northern Power Billing Office (Fictional)',
                    'category' => Cat::Utility,
                    'division' => 'Rangpur', 'district' => 'Dinajpur',
                    'description' => 'Imaginary utility office used to demonstrate de-duplication.',
                    'is_active' => true,
                ],
                'cases' => [
                    ['dup-a', $V, 'resolved', '2026-02-10', 6],
                    ['dup-a', $V, 'resolved', '2026-02-10', 6],
                    ['dup-a', $V, 'resolved', '2026-02-10', 6],
                    ['dup-b', $V, 'unresolved', '2026-03-22', 50],
                    ['dup-b', $V, 'unresolved', '2026-03-22', 50],
                    [null, $V, 'resolved', '2026-05-04', 9],
                    [null, $V, 'partially_resolved', '2026-06-18', 20],
                    [null, $V, 'resolved', '2026-08-29', 4],
                    [null, 'disputed', 'pending', '2026-09-30', null],
                ],
            ],

            // 7. Changed outcome: case "ferry-x" was first recorded unresolved,
            //    a later verified record says resolved. Only the latest record counts.
            'coastal-ferry' => [
                'attributes' => [
                    'name' => 'Coastal Ferry Ticket Counter (Fictional)',
                    'category' => Cat::Transport,
                    'division' => 'Barishal', 'district' => 'Bhola',
                    'description' => 'Imaginary ferry counter used to demonstrate an outcome change.',
                    'is_active' => true,
                ],
                'cases' => [
                    ['ferry-x', $V, 'unresolved', '2026-03-01', 35],
                    ['ferry-x', $V, 'resolved', '2026-06-15', 35],
                    [null, $V, 'resolved', '2026-04-12', 10],
                    [null, $V, 'partially_resolved', '2026-05-09', 18],
                    [null, $V, 'resolved', '2026-07-23', 7],
                    [null, $V, 'unresolved', '2026-09-02', null],
                ],
            ],

            // 8. Brand new, nothing recorded at all.
            'passport-desk' => [
                'attributes' => [
                    'name' => 'Brahmaputra Passport Help Desk (Fictional)',
                    'category' => Cat::PublicService,
                    'division' => 'Mymensingh', 'district' => 'Mymensingh',
                    'description' => 'Imaginary help desk with no case outcomes yet.',
                    'is_active' => true,
                ],
                'cases' => [],
            ],

            // 9. Inactive: hidden from every public page and API.
            'archived-office' => [
                'attributes' => [
                    'name' => 'Old Town Records Office (Fictional, inactive)',
                    'category' => Cat::PublicService,
                    'division' => 'Dhaka', 'district' => 'Dhaka',
                    'description' => 'Imaginary inactive record, hidden from the public.',
                    'is_active' => false,
                ],
                'cases' => [
                    [null, $V, 'resolved', '2026-01-20', 3],
                ],
            ],
        ];
    }
}
