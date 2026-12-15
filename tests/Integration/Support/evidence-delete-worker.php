<?php

use App\Models\EvidenceItem;
use App\Models\User;
use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Gate;

// Worker receives disposable connection/key material in its environment only.
require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode(getenv('TU_MYSQL_RACE_CONFIG'), true, flags: JSON_THROW_ON_ERROR);
if (! preg_match('/^tu_test_[a-z0-9_]+$/', $input['connection']['database'] ?? '')) {
    exit(2);
}
config([
    'database.connections.mysql_race' => $input['connection'], 'database.default' => 'mysql_race',
    'evidence' => $input['evidence'], 'duplicate_detection.enabled' => false,
]);
$item = EvidenceItem::with('report')->findOrFail($input['item']);
$user = User::findOrFail($input['user']);
Gate::forUser($user)->authorize('delete', $item);
file_put_contents($input['barrier'].'/authorized', 'authorized');
$deadline = microtime(true) + 10;
while (! is_file($input['barrier'].'/go') && microtime(true) < $deadline) {
    usleep(20000);
    clearstatcache();
}
file_put_contents($input['barrier'].'/deleting', 'deleting');
try {
    app(EvidenceVaultService::class)->delete($item, $user);
    file_put_contents($input['barrier'].'/result', 'unexpected_delete');
} catch (AuthorizationException) {
    file_put_contents($input['barrier'].'/result', 'denied_after_submit');
} catch (Throwable) {
    file_put_contents($input['barrier'].'/result', 'unexpected_failure');
}
