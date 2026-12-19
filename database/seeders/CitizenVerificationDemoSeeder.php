<?php

namespace Database\Seeders;

use App\Models\CitizenVerificationRequest;
use App\Models\User;
use App\Services\CitizenVerification\FictionalTestCard;
use App\Services\CitizenVerification\VerificationRequestService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

/**
 * FICTIONAL demo data for Anonymous Reporting and Verified Citizen Badge (Member-3).
 *
 * Creates three fictional citizens with pending requests (images are drawn
 * on the fly and marked "TEST DOCUMENT — NOT VALID ID"), plus one local
 * administrator. Never runs in production. Safe to run twice.
 *
 *   php artisan db:seed --class=CitizenVerificationDemoSeeder
 */
class CitizenVerificationDemoSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'verification-admin@example.test';

    public const CITIZENS = [
        ['Test Citizen A', 'citizen-a@example.test'],
        ['Test Citizen B', 'citizen-b@example.test'],
        ['Test Citizen C', 'citizen-c@example.test'],
    ];

    public function run(VerificationRequestService $service): void
    {
        if (app()->environment('production')) {
            return;
        }

        $admin = User::firstOrCreate(
            ['email' => self::ADMIN_EMAIL],
            ['name' => 'Verification Admin (Test)', 'password' => Hash::make('password')]
        );
        $admin->forceFill(['is_admin' => true])->save();

        foreach (self::CITIZENS as $index => [$name, $email]) {
            $citizen = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make('password')]);

            if (CitizenVerificationRequest::query()->where('user_id', $citizen->id)->exists()) {
                continue;
            }

            $path = FictionalTestCard::writeTemporary($name, $index + 1);

            try {
                $service->submit($citizen, new UploadedFile($path, 'fictional-test-card.png', 'image/png', null, true));
            } finally {
                @unlink($path);
            }
        }

        $this->command?->info('Fictional verification data ready. Admin: '.self::ADMIN_EMAIL.' / password');
    }
}
