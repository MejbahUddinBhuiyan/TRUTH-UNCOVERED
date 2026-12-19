<?php

use App\Models\User;
use App\Services\OfflineRecoveryService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

$runtime = realpath((string) getenv('TU_E2E_RUNTIME'));
if ($runtime === false || ! is_file($runtime.'/testing.sqlite') || filesize($runtime.'/testing.sqlite') !== 0) {
    throw new RuntimeException('Browser fixture setup requires a new empty isolated SQLite file.');
}

require __DIR__.'/bootstrap.php';
Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
app(OfflineRecoveryService::class)->provisionNewInstallation();
$accounts = [];
foreach (['citizen', 'other', 'administrator'] as $role) {
    $user = User::factory()->create([
        'name' => 'Fictional E2E '.ucfirst($role),
        'email' => 'e2e-'.$role.'@example.test',
        'password' => Hash::make((string) getenv('TU_E2E_PASSWORD')),
    ]);
    if ($role === 'administrator') {
        $user->forceFill(['is_admin' => true])->save();
    }
    $accounts[$role] = ['id' => (string) $user->id, 'email' => $user->email, 'account_id' => $user->offlineAccountId()];
}
$image = imagecreatetruecolor(240, 140);
imagefill($image, 0, 0, imagecolorallocate($image, 7, 101, 93));
imagestring($image, 5, 35, 60, 'FICTIONAL EVIDENCE', imagecolorallocate($image, 255, 255, 255));
imagepng($image, $runtime.'/fictional.png');
imagedestroy($image);
file_put_contents($runtime.'/fictional.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer << /Root 1 0 R >>\n%%EOF\nFictional evidence for isolated university testing only.\n");
file_put_contents($runtime.'/fixture.json', json_encode([
    'database' => $runtime.'/testing.sqlite',
    'password' => getenv('TU_E2E_PASSWORD'),
    'control' => getenv('TU_E2E_CONTROL'),
    'accounts' => $accounts,
    'files' => ['image' => $runtime.'/fictional.png', 'pdf' => $runtime.'/fictional.pdf'],
], JSON_THROW_ON_ERROR));
