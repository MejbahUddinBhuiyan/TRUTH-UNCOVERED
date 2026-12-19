<?php

namespace Database\Seeders;

use App\Models\DuplicateReportMatch;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * FICTIONAL demo data for the Duplicate Detector. Local development only:
 *   php artisan db:seed --class=DuplicateDemoSeeder
 * Creates reports A (road damage), B (paraphrase of A) and C (unrelated),
 * plus one pending suggestion A-B so the admin pages have something to show.
 * It does not call the AI service; use `php artisan duplicates:analyze` for that.
 */
class DuplicateDemoSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'dup-demo-citizen@example.test'],
            ['name' => 'Demo Citizen (fictional)', 'password' => 'password']
        );

        $date = now()->subDay()->toDateString();

        $a = Report::factory()->submitted()->create([
            'user_id' => $user->id, 'title' => 'Road damage near fictional central market',
            'description' => 'A large pothole near the fictional central market has caused several road accidents.',
            'category' => 'Hazard', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'upazila_or_location' => 'Fictional Central Market', 'latitude' => 23.8103, 'longitude' => 90.4125,
            'incident_date' => $date, 'incident_time' => '10:30',
        ]);

        $b = Report::factory()->submitted()->create([
            'user_id' => $user->id, 'title' => 'Dangerous pothole beside market',
            'description' => 'Vehicles are having accidents because of a damaged road beside the fictional market.',
            'category' => 'Hazard', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'upazila_or_location' => 'Fictional Central Market', 'latitude' => 23.8109, 'longitude' => 90.4129,
            'incident_date' => $date, 'incident_time' => '11:15',
        ]);

        Report::factory()->submitted()->create([
            'user_id' => $user->id, 'title' => 'Fictional clerk asked for a bribe',
            'description' => 'A clerk at a fictional city office demanded cash to approve a trade licence.',
            'category' => 'Bribery', 'division' => 'Chattogram', 'district' => 'Chattogram',
            'upazila_or_location' => 'Fictional Port Road', 'latitude' => 22.3569, 'longitude' => 91.7832,
            'incident_date' => $date, 'incident_time' => '14:00',
        ]);

        [$lo, $hi] = DuplicateReportMatch::canonicalPair($a->id, $b->id);
        DuplicateReportMatch::updateOrCreate(
            ['report_a_id' => $lo, 'report_b_id' => $hi],
            [
                'text_similarity' => 0.9100, 'location_similarity' => 0.9800, 'distance_km' => 0.080,
                'time_similarity' => 1.0000, 'overall_similarity' => 0.9330,
                'match_reason_codes' => ['SIMILAR_DESCRIPTION', 'SAME_CATEGORY', 'NEARBY_GPS', 'SIMILAR_TIME'],
                'review_status' => DuplicateReportMatch::PENDING,
            ]
        );
    }
}
