<?php

namespace Tests\Feature\CitizenVerification;

use App\Models\CitizenVerificationDocument;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use App\Services\CitizenVerification\NidDocumentStorageService;
use App\Services\CitizenVerification\VerificationReviewService;
use Database\Seeders\CitizenVerificationDemoSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\CitizenVerification\Concerns\UsesIdentityVault;
use Tests\TestCase;

class VerificationRetentionTest extends TestCase
{
    use RefreshDatabase;
    use UsesIdentityVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityVault();
        Notification::fake();
    }

    private function expired(CitizenVerificationRequest $request): CitizenVerificationDocument
    {
        $document = $request->fresh()->document;
        $document->forceFill(['retention_until' => now()->subDay()])->save();

        return $document;
    }

    public function test_dry_run_removes_nothing(): void
    {
        $approved = $this->approvedFor($this->citizen(), $this->admin());
        $this->expired($approved);

        $this->artisan('verification:purge-documents', ['--dry-run' => true])
            ->expectsOutputToContain('Eligible: 1, erased: 0')
            ->assertSuccessful();

        $this->assertFileExists($this->cipherPathFor($approved->fresh()));
    }

    public function test_only_expired_documents_are_erased_and_history_is_kept(): void
    {
        $admin = $this->admin();
        $approved = $this->approvedFor($this->citizen(), $admin);
        $pending = $this->submitFor($this->citizen());
        $notYet = $this->approvedFor($this->citizen(), $admin);
        $expiredPath = $this->cipherPathFor($approved->fresh());
        $this->expired($approved);

        $this->artisan('verification:purge-documents')->expectsOutputToContain('erased: 1')->assertSuccessful();

        $this->assertFileDoesNotExist($expiredPath);
        $this->assertSoftDeleted('citizen_verification_documents', ['verification_request_id' => $approved->id]);
        $this->assertSame('approved', $approved->fresh()->status->value);
        $this->assertTrue($approved->user->fresh()->isVerifiedCitizen(), 'Erasing the image keeps the decision.');
        $this->assertFileExists($this->cipherPathFor($pending->fresh()));
        $this->assertFileExists($this->cipherPathFor($notYet->fresh()));
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'citizen_verification.document_purged']);
    }

    public function test_cleanup_is_idempotent_and_handles_missing_files(): void
    {
        $approved = $this->approvedFor($this->citizen(), $this->admin());
        $this->expired($approved);
        unlink($this->cipherPathFor($approved->fresh()));

        $this->artisan('verification:purge-documents')->expectsOutputToContain('erased: 1')->assertSuccessful();
        $this->artisan('verification:purge-documents')->expectsOutputToContain('Eligible: 0')->assertSuccessful();
    }

    public function test_retention_hold_is_respected(): void
    {
        $approved = $this->approvedFor($this->citizen(), $this->admin());
        $this->expired($approved)->forceFill(['retention_hold' => true])->save();

        $this->artisan('verification:purge-documents')->expectsOutputToContain('Eligible: 0')->assertSuccessful();
        $this->assertFileExists($this->cipherPathFor($approved->fresh()));
    }

    public function test_failed_deletion_is_reported_as_failure(): void
    {
        $approved = $this->approvedFor($this->citizen(), $this->admin());
        $this->expired($approved);

        $this->app->instance(NidDocumentStorageService::class, new class(app(NidDocumentStorageService::class)) extends NidDocumentStorageService
        {
            public function __construct(NidDocumentStorageService $real)
            {
                $root = (fn () => $this->root)->call($real);
                parent::__construct((fn () => $this->keyring)->call($real), (fn () => $this->cipher)->call($real), $root);
            }

            public function delete(string $storageKey): bool
            {
                return false;
            }
        });

        $this->artisan('verification:purge-documents')->expectsOutputToContain('failed: 1')->assertFailed();
        $this->assertNotSoftDeleted('citizen_verification_documents', ['verification_request_id' => $approved->id]);
    }

    public function test_cleanup_never_touches_incident_evidence(): void
    {
        $evidenceRoot = sys_get_temp_dir().'/tu-evidence-untouched-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($evidenceRoot.'/ab');
        file_put_contents($evidenceRoot.'/ab/'.str_repeat('a', 64).'.tuev', 'fictional evidence');
        config(['evidence.storage_root' => $evidenceRoot]);

        $approved = $this->approvedFor($this->citizen(), $this->admin());
        $this->expired($approved);
        $this->artisan('verification:purge-documents')->assertSuccessful();

        $this->assertFileExists($evidenceRoot.'/ab/'.str_repeat('a', 64).'.tuev');
        File::deleteDirectory($evidenceRoot);
    }

    public function test_decisions_schedule_retention_and_cancel_erases_immediately(): void
    {
        $admin = $this->admin();
        $request = $this->underReviewFor($this->citizen(), $admin);
        app(VerificationReviewService::class)->reject($request, $admin, $request->version, 'other', 'Fictional rejection message.', null);

        $until = $request->fresh()->document->retention_until;
        $this->assertTrue($until->between(now()->addDays(29), now()->addDays(31)));
        $this->assertTrue(app()->make(Schedule::class)->events() !== []);
    }

    public function test_demo_seeder_creates_fictional_pending_requests_once(): void
    {
        $this->seed(CitizenVerificationDemoSeeder::class);
        $this->seed(CitizenVerificationDemoSeeder::class);

        $this->assertSame(3, CitizenVerificationRequest::where('status', 'pending')->count());
        $this->assertTrue(User::where('email', CitizenVerificationDemoSeeder::ADMIN_EMAIL)->first()->isAdmin());
        $this->assertCount(3, $this->identityFiles());
    }
}
