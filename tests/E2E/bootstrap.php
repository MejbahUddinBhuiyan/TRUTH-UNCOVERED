<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$runtime = realpath((string) getenv('TU_E2E_RUNTIME'));
$testing = realpath(dirname(__DIR__, 2).'/storage/framework/testing');
if ($runtime === false || $testing === false || ! str_starts_with($runtime, $testing.DIRECTORY_SEPARATOR)
    || ! str_starts_with(basename($runtime), 'offline-browser-')) {
    throw new RuntimeException('The isolated browser runtime guard failed.');
}

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Kernel::class)->bootstrap();
// Browser fixtures must never contact an external provider, even if the local
// application has real server-side credentials configured.
Http::preventStrayRequests();
config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.database' => $runtime.'/testing.sqlite',
    'session.driver' => 'file',
    'session.files' => $runtime.'/storage/framework/sessions',
    'cache.default' => 'file',
    'cache.stores.file.path' => $runtime.'/storage/framework/cache/data',
    'evidence.storage_root' => $runtime.'/storage/app/private/vault',
    'offline.recovery_key_path' => $runtime.'/storage/app/private/offline-recovery.key',
]);
DB::purge();
if (! $app->environment('testing') || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== realpath($runtime.'/testing.sqlite')) {
    throw new RuntimeException('Browser tests must use their dedicated SQLite file.');
}
$app->make(Vite::class)->useHotFile($runtime.'/unused-hot');

return $app;
