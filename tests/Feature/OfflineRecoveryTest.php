<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private string $keyDirectory;

    private static ?string $testPem = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->keyDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tu-offline-recovery-test-'.bin2hex(random_bytes(8));
        config(['offline.recovery_key_path' => $this->keyDirectory.DIRECTORY_SEPARATOR.'recovery.key']);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->keyDirectory));
        File::ensureDirectoryExists($this->keyDirectory);
        if (self::$testPem === null) {
            $key = openssl_pkey_new(['config' => config_path('offline-openssl.cnf'), 'private_key_bits' => 4096]);
            openssl_pkey_export($key, self::$testPem, null, ['config' => config_path('offline-openssl.cnf')]);
        }
        file_put_contents(config('offline.recovery_key_path'), Crypt::encryptString(self::$testPem));
    }

    private function envelope(User $user, array $changes = []): array
    {
        $public = $this->getJson(route('reports.offline-api.public-key'))->assertOk()->json();
        $workspace = (string) Str::uuid();
        $plaintext = json_encode([
            'version' => 2, 'workspace_id' => $workspace, 'account_id' => $user->offlineAccountId(),
            'secret' => base64_encode(random_bytes(32)), ...$changes,
        ], JSON_THROW_ON_ERROR);
        $this->assertTrue(openssl_public_encrypt($plaintext, $wrapped, $public['public_key'], OPENSSL_PKCS1_OAEP_PADDING));

        return [
            'workspace_id' => $workspace, 'intended_email' => $user->email, 'account_id' => $user->offlineAccountId(),
            'wrapped_key' => base64_encode($wrapped), 'key_id' => $public['key_id'],
        ];
    }

    private function enrolledEnvelope(User $user, array $enrollment, array $changes = []): array
    {
        $workspace = (string) Str::uuid();
        $plaintext = json_encode([
            'version' => 3, 'workspace_id' => $workspace, 'account_id' => $user->offlineAccountId(),
            'secret' => base64_encode(random_bytes(32)), 'enrollment_hash' => hash('sha256', $enrollment['enrollment_proof']),
            ...$changes,
        ], JSON_THROW_ON_ERROR);
        $this->assertTrue(openssl_public_encrypt($plaintext, $wrapped, $enrollment['public_key'], OPENSSL_PKCS1_OAEP_PADDING));

        return [
            'workspace_id' => $workspace, 'intended_email' => $user->email, 'account_id' => $user->offlineAccountId(),
            'wrapped_key' => base64_encode($wrapped), 'key_id' => $enrollment['key_id'],
            'enrollment_proof' => $enrollment['enrollment_proof'],
        ];
    }

    public function test_normal_login_enrolls_write_only_preparation_and_logout_rejects_all_private_access(): void
    {
        $user = User::factory()->create(['email' => 'fictional-enrolled@example.test', 'password' => 'FictionalEnrollment123']);
        $url = route('reports.offline-api.enrollment');
        $this->postJson($url)->assertUnauthorized()->assertJsonMissingPath('enrollment_proof');
        $this->postJson('/login', ['email' => $user->email, 'password' => 'FictionalEnrollment123'])->assertOk();
        $enrollment = $this->postJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('account_id', $user->offlineAccountId())->assertJsonPath('envelope_version', 3)
            ->assertJsonMissingPath('secret')->assertJsonMissingPath('password')->json();
        $this->assertSame(90 * 86400, strtotime($enrollment['expires_at']) - strtotime($enrollment['issued_at']));
        $claims = json_decode(Crypt::decryptString($enrollment['enrollment_proof']), true, 8, JSON_THROW_ON_ERROR);
        $this->assertSame('offline-write-only', $claims['purpose']);
        $input = $this->enrolledEnvelope($user, $enrollment);
        $this->postJson('/logout')->assertRedirect();
        $this->assertGuest();
        $this->getJson(route('reports.offline-api.context'))->assertOk()->assertJsonPath('role', 'guest')->assertJsonPath('account_id', null);
        $this->postJson(route('reports.offline-api.recover-key'), $input)->assertUnauthorized()->assertJsonMissingPath('secret');
        $this->postJson(route('reports.offline-api.sync'), ['enrollment_proof' => $enrollment['enrollment_proof']])->assertUnauthorized();
        $this->postJson('/login', ['email' => $user->email, 'password' => 'FictionalEnrollment123'])->assertOk();
        $this->postJson(route('reports.offline-api.recover-key'), $input)->assertOk()->assertJsonPath('account_id', $user->offlineAccountId());
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('evidence_items', 0);
        $this->assertDatabaseCount('offline_drafts', 0);
    }

    public function test_enrollment_proof_tampering_missing_proof_and_sealed_hash_mismatch_fail_closed(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->actingAs($user)->postJson(route('reports.offline-api.enrollment'))->assertOk()->json();
        $url = route('reports.offline-api.recover-key');
        $input = $this->enrolledEnvelope($user, $enrollment);
        $this->postJson($url, array_diff_key($input, ['enrollment_proof' => true]))->assertUnprocessable()->assertJsonMissingPath('secret');
        $this->postJson($url, [...$input, 'enrollment_proof' => 'fictional-tampered-proof'])->assertUnprocessable()->assertJsonMissingPath('secret');
        $tampered = [...$enrollment, 'enrollment_proof' => 'fictional-tampered-proof'];
        $this->postJson($url, $this->enrolledEnvelope($user, $tampered))->assertUnprocessable()->assertJsonMissingPath('secret');
        $this->postJson($url, $this->enrolledEnvelope($user, $enrollment, ['enrollment_hash' => str_repeat('0', 64)]))
            ->assertUnprocessable()->assertJsonMissingPath('secret');
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_scalar_envelopes_and_invalid_enrollment_claims_are_validation_errors(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->actingAs($user)->postJson(route('reports.offline-api.enrollment'))->assertOk()->json();
        $input = $this->enrolledEnvelope($user, $enrollment);
        $url = route('reports.offline-api.recover-key');
        foreach ([null, false, 7, 'fictional-scalar'] as $scalar) {
            $this->assertTrue(openssl_public_encrypt(json_encode($scalar, JSON_THROW_ON_ERROR), $wrapped, $enrollment['public_key'], OPENSSL_PKCS1_OAEP_PADDING));
            $this->postJson($url, [...$input, 'wrapped_key' => base64_encode($wrapped)])->assertUnprocessable()->assertJsonMissingPath('secret');
        }
        $claims = json_decode(Crypt::decryptString($enrollment['enrollment_proof']), true, 8, JSON_THROW_ON_ERROR);
        foreach ([
            ['purpose' => 'fictional-other-purpose'], ['key_id' => str_repeat('0', 64)],
            ['issued_at' => now()->addHours(2)->getTimestamp()], ['expires_at' => $claims['issued_at']],
        ] as $changes) {
            // Synthetic signed malformed claims use only this test application's key.
            $invalid = [...$enrollment, 'enrollment_proof' => Crypt::encryptString(json_encode([...$claims, ...$changes], JSON_THROW_ON_ERROR))];
            $this->postJson($url, $this->enrolledEnvelope($user, $invalid))->assertUnprocessable()->assertJsonMissingPath('secret');
        }
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_enrollment_cannot_cross_accounts_or_survive_account_recreation_but_allows_email_change(): void
    {
        $user = User::factory()->create(['email' => 'fictional-enrollment-old@example.test']);
        $enrollment = $this->actingAs($user)->postJson(route('reports.offline-api.enrollment'))->assertOk()->json();
        $input = $this->enrolledEnvelope($user, $enrollment);
        $url = route('reports.offline-api.recover-key');
        $other = User::factory()->create();
        $this->actingAs($other)->postJson($url, $input)->assertConflict()->assertJsonMissingPath('secret');
        $this->postJson($url, [...$input, 'account_id' => $other->offlineAccountId(), 'intended_email' => $other->email])
            ->assertConflict()->assertJsonMissingPath('secret');
        // A proof from another account cannot authorize a newly sealed envelope either.
        $this->postJson($url, $this->enrolledEnvelope($other, $enrollment))->assertUnprocessable()->assertJsonMissingPath('secret');
        $user->update(['email' => 'fictional-enrollment-new@example.test']);
        $this->actingAs($user)->postJson($url, $input)->assertOk()->assertJsonPath('email', $user->email);
        $id = $user->id;
        $email = $user->email;
        $user->delete();
        $replacement = User::factory()->create(['id' => $id, 'email' => $email]);
        $this->actingAs($replacement)->postJson($url, $input)->assertConflict()->assertJsonMissingPath('secret');
        $this->postJson($url, [...$input, 'account_id' => $replacement->offlineAccountId()])->assertConflict()->assertJsonMissingPath('secret');
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_revoked_citizen_context_and_login_remain_reachable_but_enrollment_and_recovery_are_denied(): void
    {
        $user = User::factory()->create(['email' => 'fictional-enrollment-revoked@example.test', 'password' => 'FictionalEnrollment123']);
        $enrollment = $this->actingAs($user)->postJson(route('reports.offline-api.enrollment'))->assertOk()->json();
        $input = $this->enrolledEnvelope($user, $enrollment);
        $user->forceFill(['offline_access_revoked_at' => now()])->save();
        $this->getJson(route('reports.offline-api.context'))->assertOk()->assertJsonPath('role', 'citizen')
            ->assertJsonPath('offline_status', 'revoked')->assertJsonPath('account_id', null);
        $this->postJson(route('reports.offline-api.enrollment'))->assertConflict()->assertJsonMissingPath('enrollment_proof');
        $this->postJson(route('reports.offline-api.recover-key'), $input)->assertConflict()->assertJsonMissingPath('secret');
        $this->postJson('/logout')->assertRedirect();
        $this->postJson('/login', ['email' => $user->email, 'password' => 'FictionalEnrollment123'])->assertOk()
            ->assertJsonPath('authenticated', true)->assertJsonPath('offline_status', 'revoked')->assertJsonPath('account_id', null);
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_expired_enrollment_preserves_recovery_of_pending_ciphertext_after_legitimate_login(): void
    {
        $user = User::factory()->create();
        $enrollment = $this->actingAs($user)->postJson(route('reports.offline-api.enrollment'))->assertOk()->json();
        $input = $this->enrolledEnvelope($user, $enrollment);
        $wrapped = $input['wrapped_key'];
        $this->travel(100)->days();
        $this->postJson(route('reports.offline-api.recover-key'), $input)->assertOk()->assertJsonPath('account_id', $user->offlineAccountId());
        $this->assertSame($wrapped, $input['wrapped_key']);
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_enrollment_requires_citizen_session_and_csrf_and_returns_only_public_preparation_material(): void
    {
        $url = route('reports.offline-api.enrollment');
        $this->actingAs(User::factory()->admin()->create())->postJson($url)->assertForbidden()->assertJsonMissingPath('enrollment_proof');
        $this->actingAs(User::factory()->create());
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->withSession(['_token' => 'fictional-enrollment-csrf']);
        $this->postJson($url)->assertStatus(419)->assertJsonMissingPath('enrollment_proof');
        $response = $this->postJson($url, [], ['X-CSRF-TOKEN' => 'fictional-enrollment-csrf'])->assertOk();
        $this->assertEqualsCanonicalizing([
            'public_key', 'key_id', 'issued_at', 'expires_at', 'envelope_version', 'account_id', 'enrollment_proof',
        ], array_keys($response->json()));
        $this->assertStringNotContainsString('PRIVATE KEY', $response->getContent());
        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('evidence_items', 0);
    }

    public function test_guest_can_read_only_an_existing_public_key_and_private_material_is_preserved_encrypted(): void
    {
        $response = $this->getJson(route('reports.offline-api.public-key'))->assertOk()
            ->assertJsonStructure(['public_key', 'key_id'])->assertJsonMissingPath('secret');
        $public = $response->json();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(4096, openssl_pkey_get_details(openssl_pkey_get_public($public['public_key']))['bits']);
        $path = config('offline.recovery_key_path');
        $ciphertext = file_get_contents($path);
        $this->assertStringNotContainsString('PRIVATE KEY', $ciphertext);
        $this->getJson(route('reports.offline-api.public-key'))->assertJsonPath('key_id', $public['key_id']);
        $this->assertSame($ciphertext, file_get_contents($path));
        file_put_contents($path, 'corrupt-existing-key');
        $this->getJson(route('reports.offline-api.public-key'))->assertStatus(500)->assertJsonPath('code', 'SERVER_ERROR');
        $this->assertSame('corrupt-existing-key', file_get_contents($path));
    }

    public function test_normal_authenticated_citizen_can_recover_only_a_matching_sealed_workspace(): void
    {
        $user = User::factory()->create();
        $secret = base64_encode(random_bytes(32));
        $input = $this->envelope($user, ['secret' => $secret]);
        $url = route('reports.offline-api.recover-key');
        $this->postJson($url, $input)->assertUnauthorized()->assertJsonMissingPath('secret');
        $response = $this->actingAs($user)->postJson($url, $input)->assertOk()
            ->assertExactJson(['secret' => $secret, 'owner' => (string) $user->id, 'account_id' => $user->offlineAccountId(), 'email' => $user->email]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->postJson($url, [...$input, 'workspace_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonMissingPath('secret');
        $this->postJson($url, [...$input, 'wrapped_key' => base64_encode(random_bytes(512))])->assertUnprocessable()->assertJsonMissingPath('secret');
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_wrong_account_and_administrator_cannot_recover_another_citizens_material(): void
    {
        $user = User::factory()->create();
        $input = $this->envelope($user);
        $url = route('reports.offline-api.recover-key');
        $other = User::factory()->create();
        $this->actingAs($other)->postJson($url, $input)->assertConflict()
            ->assertJsonPath('code', 'ACCOUNT_CHANGED')->assertJsonMissingPath('secret');
        // Changing the outer email cannot reassign the sealed inner identity.
        $this->postJson($url, [...$input, 'intended_email' => $other->email, 'account_id' => $other->offlineAccountId()])->assertConflict()->assertJsonMissingPath('secret');
        $this->actingAs(User::factory()->admin()->create())->postJson($url, $input)->assertForbidden()->assertJsonMissingPath('secret');
    }

    public function test_recovery_requires_csrf_and_json_login_reuses_existing_authentication(): void
    {
        $user = User::factory()->create(['email' => 'fictional-recovery@example.test', 'password' => 'FictionalPassword123']);
        $this->postJson('/login', ['email' => $user->email, 'password' => 'Incorrect123'])
            ->assertUnprocessable()->assertJsonPath('code', 'AUTH_REQUIRED');
        $this->assertGuest();
        $this->postJson('/login', ['email' => $user->email, 'password' => 'FictionalPassword123'])
            ->assertOk()->assertJsonPath('authenticated', true)->assertJsonPath('owner', (string) $user->id);
        $this->assertAuthenticatedAs($user);
        $input = $this->envelope($user);
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->withSession(['_token' => 'synthetic-recovery-csrf']);
        $this->postJson(route('reports.offline-api.recover-key'), $input)->assertStatus(419)->assertJsonMissingPath('secret');
        $this->postJson(route('reports.offline-api.recover-key'), $input, ['X-CSRF-TOKEN' => 'synthetic-recovery-csrf'])
            ->assertOk()->assertJsonStructure(['secret', 'owner', 'email']);
    }

    public function test_public_offline_checks_do_not_consume_the_normal_login_rate_limit(): void
    {
        $user = User::factory()->create(['email' => 'fictional-rate-limit@example.test', 'password' => 'FictionalPassword123']);
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->getJson(route('reports.offline-api.context'))->assertOk();
            $this->getJson(route('reports.offline-api.public-key'))->assertOk();
        }
        $this->postJson('/login', ['email' => $user->email, 'password' => 'FictionalPassword123'])
            ->assertOk()->assertJsonPath('owner', (string) $user->id);
    }

    public function test_deleted_account_and_same_email_registration_cannot_recover_previous_account(): void
    {
        $previous = User::factory()->create(['email' => 'fictional-reused@example.test']);
        $input = $this->envelope($previous);
        $previousIdentity = $previous->offlineAccountId();
        $previousNumericId = $previous->id;
        $previous->delete();
        $replacement = User::factory()->create(['id' => $previousNumericId, 'email' => 'fictional-reused@example.test']);
        $this->assertSame($previousNumericId, $replacement->id);
        $this->assertNotSame($previousIdentity, $replacement->offlineAccountId());
        $url = route('reports.offline-api.recover-key');
        $this->actingAs($replacement)->postJson($url, $input)->assertConflict()->assertJsonMissingPath('secret');
        $this->postJson($url, [...$input, 'account_id' => $replacement->offlineAccountId()])
            ->assertConflict()->assertJsonMissingPath('secret');
    }

    public function test_previously_authenticated_workspace_survives_email_change(): void
    {
        $user = User::factory()->create();
        $input = $this->envelope($user);
        $identity = $user->offlineAccountId();
        $user->update(['email' => 'fictional-changed@example.test']);
        $this->assertSame($identity, $user->offlineAccountId());
        $this->actingAs($user)->postJson(route('reports.offline-api.recover-key'), $input)
            ->assertOk()->assertJsonPath('email', $user->email)->assertJsonPath('account_id', $identity);
    }

    public function test_email_only_compatibility_and_provisional_envelopes_fail_closed(): void
    {
        $user = User::factory()->create();
        $public = $this->getJson(route('reports.offline-api.public-key'))->assertOk()->json();
        $workspace = (string) Str::uuid();
        $url = route('reports.offline-api.recover-key');
        foreach ([
            ['workspace_id' => $workspace, 'email' => $user->email, 'secret' => base64_encode(random_bytes(32))],
            ['version' => 2, 'workspace_id' => $workspace, 'account_id' => null, 'secret' => base64_encode(random_bytes(32))],
        ] as $envelope) {
            openssl_public_encrypt(json_encode($envelope, JSON_THROW_ON_ERROR), $wrapped, $public['public_key'], OPENSSL_PKCS1_OAEP_PADDING);
            $this->actingAs($user)->postJson($url, [
                'workspace_id' => $workspace, 'account_id' => $user->offlineAccountId(),
                'intended_email' => $user->email, 'wrapped_key' => base64_encode($wrapped), 'key_id' => $public['key_id'],
            ])->assertUnprocessable()->assertJsonMissingPath('secret');
        }
    }

    public function test_revocation_rejects_recovery_without_rotating_account_identity(): void
    {
        $user = User::factory()->create();
        $input = $this->envelope($user);
        $identity = $user->offlineAccountId();
        $user->forceFill(['offline_access_revoked_at' => now()])->save();
        $this->actingAs($user)->postJson(route('reports.offline-api.recover-key'), $input)
            ->assertConflict()->assertJsonPath('code', 'ACCOUNT_CHANGED')->assertJsonMissingPath('secret');
        $this->assertSame($identity, $user->fresh()->offline_account_id);
    }

    public function test_missing_empty_or_corrupt_established_key_is_never_replaced(): void
    {
        $public = $this->getJson(route('reports.offline-api.public-key'))->assertOk()->json();
        $path = config('offline.recovery_key_path');
        foreach ([null, '', 'fictional-corrupt-key'] as $fault) {
            if ($fault === null) {
                unlink($path);
            } else {
                file_put_contents($path, $fault);
            }
            $this->getJson(route('reports.offline-api.public-key'))->assertStatus(500)->assertJsonMissingPath('public_key');
            $this->artisan('offline:provision-recovery-key', ['--new-install' => true])->assertFailed();
            $this->assertSame($public['key_id'], DB::table('offline_recovery_keys')->where('id', 'primary')->value('key_id'));
            if ($fault === null) {
                $this->assertFileDoesNotExist($path);
            } else {
                $this->assertSame($fault, file_get_contents($path));
            }
        }
    }

    public function test_explicit_first_install_provisioning_and_existing_key_adoption_are_stable(): void
    {
        $originalPath = config('offline.recovery_key_path');
        $originalBytes = file_get_contents($originalPath);
        $this->getJson(route('reports.offline-api.public-key'))->assertOk();
        $this->assertSame($originalBytes, file_get_contents($originalPath));
        $this->assertDatabaseCount('offline_recovery_keys', 1);

        // A separate synthetic empty installation, never an established development key.
        DB::table('offline_recovery_keys')->delete();
        config(['offline.recovery_key_path' => $this->keyDirectory.DIRECTORY_SEPARATOR.'new-install.key']);
        $this->getJson(route('reports.offline-api.public-key'))->assertStatus(500);
        $this->assertFileDoesNotExist(config('offline.recovery_key_path'));
        $this->artisan('offline:provision-recovery-key')->assertFailed();
        $this->artisan('offline:provision-recovery-key', ['--new-install' => true])->assertSuccessful();
        $public = $this->getJson(route('reports.offline-api.public-key'))->assertOk()->json();
        $this->assertGreaterThan(strtotime($public['issued_at']), strtotime($public['expires_at']));
        $this->artisan('offline:provision-recovery-key', ['--new-install' => true])->assertFailed();
        $this->getJson(route('reports.offline-api.public-key'))->assertOk()->assertJsonPath('key_id', $public['key_id']);
        $this->assertSame($originalBytes, file_get_contents($originalPath));
    }

    public function test_stale_client_key_id_and_registry_key_mismatch_fail_closed(): void
    {
        $user = User::factory()->create();
        $input = $this->envelope($user);
        $this->actingAs($user)->postJson(route('reports.offline-api.recover-key'), [...$input, 'key_id' => str_repeat('0', 64)])
            ->assertUnprocessable()->assertJsonMissingPath('secret');
        $path = config('offline.recovery_key_path');
        $before = file_get_contents($path);
        DB::table('offline_recovery_keys')->update(['key_id' => str_repeat('0', 64)]);
        $this->getJson(route('reports.offline-api.public-key'))->assertStatus(500)->assertJsonMissingPath('public_key');
        $this->assertSame($before, file_get_contents($path));
    }
}
