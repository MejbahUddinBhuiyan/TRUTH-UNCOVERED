<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OfflineReauthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'FictionalReauthentication123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_current_citizen_can_confirm_a_live_author_action_without_switching_accounts(): void
    {
        $user = User::factory()->create(['email' => 'fictional-author@example.test', 'password' => self::PASSWORD]);
        $response = $this->actingAs($user)->postJson(route('reports.offline-api.reauthenticate'), [
            'email' => strtoupper($user->email), 'password' => self::PASSWORD,
        ])->assertOk()->assertExactJson([
            'authenticated' => true, 'owner' => (string) $user->id, 'account_id' => $user->offlineAccountId(), 'role' => 'citizen',
        ]);
        $this->assertAuthenticatedAs($user);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString(self::PASSWORD, $response->getContent());
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_incorrect_credentials_or_another_email_cannot_change_the_authenticated_account(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $other = User::factory()->create(['password' => self::PASSWORD]);
        $this->actingAs($user)->postJson(route('reports.offline-api.reauthenticate'), [
            'email' => $user->email, 'password' => 'FictionalIncorrectPassword123',
        ])->assertUnprocessable()->assertJsonPath('code', 'AUTH_REQUIRED')->assertJsonMissingPath('account_id');
        $this->postJson(route('reports.offline-api.reauthenticate'), [
            'email' => $other->email, 'password' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonPath('code', 'AUTH_REQUIRED')->assertJsonMissingPath('account_id');
        $this->assertAuthenticatedAs($user);
    }

    public function test_guests_and_administrators_cannot_use_citizen_reauthentication(): void
    {
        $data = ['email' => 'fictional-restricted@example.test', 'password' => self::PASSWORD];
        $this->postJson(route('reports.offline-api.reauthenticate'), $data)->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create())->postJson(route('reports.offline-api.reauthenticate'), $data)->assertForbidden();
    }

    public function test_revoked_offline_identity_is_rejected_even_with_the_correct_password(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD, 'offline_access_revoked_at' => now()]);
        $this->actingAs($user)->postJson(route('reports.offline-api.reauthenticate'), [
            'email' => $user->email, 'password' => self::PASSWORD,
        ])->assertConflict()->assertJsonPath('code', 'ACCOUNT_CHANGED')->assertJsonMissingPath('account_id');
    }

    public function test_reauthentication_has_a_distinct_rate_limit(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->actingAs($user);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson(route('reports.offline-api.reauthenticate'), [
                'email' => $user->email, 'password' => 'FictionalWrongPassword123',
            ])->assertUnprocessable();
        }
        $this->postJson(route('reports.offline-api.reauthenticate'), [
            'email' => $user->email, 'password' => self::PASSWORD,
        ])->assertStatus(429);
        $this->getJson(route('reports.offline-api.context'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_reauthentication_requires_the_existing_session_csrf_token(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->actingAs($user);
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->withSession(['_token' => 'fictional-reauthentication-csrf']);
        $data = ['email' => $user->email, 'password' => self::PASSWORD];
        $this->postJson(route('reports.offline-api.reauthenticate'), $data)->assertStatus(419);
        $this->postJson(route('reports.offline-api.reauthenticate'), $data, ['X-CSRF-TOKEN' => 'fictional-reauthentication-csrf'])->assertOk();
    }
}
