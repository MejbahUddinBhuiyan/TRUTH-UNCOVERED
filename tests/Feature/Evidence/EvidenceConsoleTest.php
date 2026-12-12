<?php

namespace Tests\Feature\Evidence;

use App\Models\EvidenceItem;
use App\Models\Report;
use Database\Seeders\EvidenceDemoSeeder;
use Database\Seeders\ReportDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class EvidenceConsoleTest extends TestCase
{
    use RefreshDatabase;
    use UsesEvidenceVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvidenceVault();
    }

    private function storedPdf(): EvidenceItem
    {
        $report = Report::factory()->draft()->create();

        return $this->vault()->store($report, $report->user, $this->fakePdf());
    }

    public function test_verify_reports_ok_then_detects_tampering(): void
    {
        $item = $this->storedPdf();

        $this->artisan('evidence:verify')
            ->expectsOutputToContain('Checked: 1, failed: 0')
            ->assertSuccessful();

        $path = $this->cipherPath($item);
        file_put_contents($path, substr(file_get_contents($path), 0, -10));

        $this->artisan('evidence:verify', ['uuid' => $item->uuid])
            ->expectsOutputToContain('reason: tampered')
            ->assertFailed();
    }

    public function test_purge_erases_only_expired_soft_deleted_items(): void
    {
        $old = $this->storedPdf();
        $recent = $this->storedPdf();
        $this->vault()->delete($old, $old->uploader);
        $this->vault()->delete($recent, $recent->uploader);
        EvidenceItem::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(40)]);

        $this->artisan('evidence:purge', ['--days' => 30])->assertSuccessful();

        $this->assertNull(EvidenceItem::withTrashed()->find($old->id));
        $this->assertFileDoesNotExist($this->cipherPath($old));
        $this->assertNotNull(EvidenceItem::withTrashed()->find($recent->id));
        $this->assertFileExists($this->cipherPath($recent));
    }

    public function test_key_command_can_print_a_valid_key(): void
    {
        $this->artisan('evidence:key', ['--show' => true])
            ->expectsOutputToContain('base64:')
            ->assertSuccessful();
    }

    public function test_demo_seeder_is_encrypted_and_idempotent(): void
    {
        $this->seed(ReportDemoSeeder::class);
        $this->seed(EvidenceDemoSeeder::class);
        $this->seed(EvidenceDemoSeeder::class);

        $this->assertSame(4, EvidenceItem::count());
        $this->assertSame(2, EvidenceItem::where('kind', 'image')->whereNotNull('watermark_storage_key')->count());

        foreach (EvidenceItem::all() as $item) {
            $this->assertTrue($this->vault()->verifyIntegrity($item)['ok']);
        }
    }
}
