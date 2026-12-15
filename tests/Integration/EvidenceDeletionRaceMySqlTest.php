<?php

namespace Tests\Integration;

use App\Models\EvidenceItem;
use App\Models\Report;
use App\Models\User;
use App\Services\Reports\ReportService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

/** Opt-in only: requires an EMPTY disposable MySQL schema named tu_test_*. */
class EvidenceDeletionRaceMySqlTest extends TestCase
{
    use UsesEvidenceVault;

    public function test_delete_waits_for_submission_then_rechecks_locked_state(): void
    {
        $database = getenv('TU_MYSQL_RACE_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Deferred: supply an empty disposable TU_MYSQL_RACE_DATABASE=tu_test_* for the MySQL race.');
        }
        $this->assertMatchesRegularExpression('/^tu_test_[a-z0-9_]+$/', $database);
        $this->assertTrue(extension_loaded('pdo_mysql'));
        $this->setUpEvidenceVault();
        $connection = [...config('database.connections.mysql'), 'database' => $database];
        // A DB_URL must never override the explicitly isolated schema.
        unset($connection['url']);
        config(['database.connections.mysql_race' => $connection, 'database.default' => 'mysql_race']);
        DB::purge('mysql_race');
        $this->assertSame([], DB::select('SHOW TABLES'), 'Refusing to migrate a nonempty database. Use a fresh disposable schema.');
        Artisan::call('migrate', ['--database' => 'mysql_race', '--force' => true]);

        $user = User::factory()->create(['email' => 'fictional-mysql-race@example.test']);
        $report = Report::factory()->draft()->create(['user_id' => $user->id]);
        $item = $this->vault()->store($report, $user, $this->fakePdf());
        $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tu-race-'.bin2hex(random_bytes(8));
        File::makeDirectory($barrier);
        $environment = getenv();
        $environment['TU_MYSQL_RACE_CONFIG'] = json_encode([
            'connection' => $connection, 'evidence' => config('evidence'),
            'barrier' => $barrier, 'item' => $item->id, 'user' => $user->id,
        ], JSON_THROW_ON_ERROR);
        $process = proc_open([PHP_BINARY, base_path('tests/Integration/Support/evidence-delete-worker.php')], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes, base_path(), $environment);
        $this->assertIsResource($process);
        fclose($pipes[0]);
        try {
            $this->awaitFile($barrier.'/authorized');
            DB::transaction(function () use ($report, $user, $barrier): void {
                Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
                file_put_contents($barrier.'/go', 'go');
                $this->awaitFile($barrier.'/deleting');
                usleep(200000);
                $this->assertFileDoesNotExist($barrier.'/result', 'Deletion must wait for the report lock.');
                app(ReportService::class)->submitReport($report, $user);
            });
            $this->awaitFile($barrier.'/result');
            $this->assertSame('denied_after_submit', file_get_contents($barrier.'/result'));
            $this->assertNotNull(EvidenceItem::find($item->id));
            $this->assertTrue($report->fresh()->isSubmitted());
            $this->assertTrue($this->vault()->verifyIntegrity($item)['ok']);
        } finally {
            foreach ([1, 2] as $index) {
                fclose($pipes[$index]);
            }
            proc_terminate($process);
            proc_close($process);
            File::deleteDirectory($barrier);
        }
        // Leave the dedicated schema intact for independent forensic inspection.
    }

    private function awaitFile(string $path): void
    {
        $deadline = microtime(true) + 10;
        while (! is_file($path) && microtime(true) < $deadline) {
            usleep(20000);
            clearstatcache(true, $path);
        }
        $this->assertFileExists($path, 'Timed out at a synthetic race barrier.');
    }
}
