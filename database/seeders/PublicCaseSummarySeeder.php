<?php

namespace Database\Seeders;

use App\Models\PublicCaseSummary;
use Illuminate\Database\Seeder;

class PublicCaseSummarySeeder extends Seeder
{
    public function run(): void
    {
        $reports = [
            [
                'reference' => 'TU-DEMO-001',
                'title' => 'Fictional Road Safety Hazard',
                'summary' => 'A fictional damaged walkway '
                    .'incident created for API testing. '
                    .'This is not a real allegation.',
                'category' => 'Hazard',
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'institution_name' => 'Example Local Office',
                'incident_date' => now()
                    ->subDays(20)
                    ->toDateString(),
                'approval_status' => 'approved',
                'visibility' => 'published',
                'published_at' => now()->subDays(5),
            ],
            [
                'reference' => 'TU-DEMO-002',
                'title' => 'Fictional Service Complaint',
                'summary' => 'A fictional bribery-category '
                    .'report using imaginary information. '
                    .'This is not a real allegation.',
                'category' => 'Bribery',
                'division' => 'Chattogram',
                'district' => 'Chattogram',
                'institution_name' => 'Example Service Counter',
                'incident_date' => now()
                    ->subDays(15)
                    ->toDateString(),
                'approval_status' => 'approved',
                'visibility' => 'published',
                'published_at' => now()->subDays(3),
            ],
            [
                'reference' => 'TU-DEMO-003',
                'title' => 'Fictional Community Safety Concern',
                'summary' => 'A fictional community safety '
                    .'report created only to demonstrate '
                    .'the public report directory.',
                'category' => 'Hazard',
                'division' => 'Sylhet',
                'district' => 'Sylhet',
                'institution_name' => null,
                'incident_date' => now()
                    ->subDays(10)
                    ->toDateString(),
                'approval_status' => 'approved',
                'visibility' => 'published',
                'published_at' => now()->subDay(),
            ],
            [
                'reference' => 'TU-DEMO-004',
                'title' => 'Fictional Pending Report',
                'summary' => 'A fictional pending report '
                    .'that must not appear publicly.',
                'category' => 'Harassment',
                'division' => 'Khulna',
                'district' => 'Khulna',
                'institution_name' => null,
                'incident_date' => now()
                    ->subDays(4)
                    ->toDateString(),
                'approval_status' => 'pending',
                'visibility' => 'hidden',
                'published_at' => null,
            ],
        ];

        foreach ($reports as $report) {
            PublicCaseSummary::updateOrCreate(
                ['reference' => $report['reference']],
                $report
            );
        }
    }
}
