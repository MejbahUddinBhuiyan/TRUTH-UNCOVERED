<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CitizenAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_view_authentication_pages(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('Create your account');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in');
    }

    public function test_citizen_can_register(): void
    {
        $this->post('/register', [
            'name' => 'Example Citizen',
            'email' => 'citizen@example.test',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();

        $user = User::where(
            'email',
            'citizen@example.test'
        )->firstOrFail();

        $this->assertTrue(
            Hash::check('SecurePass123', $user->password)
        );
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'existing@example.test',
        ]);

        $this->post('/register', [
            'name' => 'Another Citizen',
            'email' => 'existing@example.test',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_password_confirmation_is_required(): void
    {
        $this->post('/register', [
            'name' => 'Example Citizen',
            'email' => 'example@example.test',
            'password' => 'SecurePass123',
            'password_confirmation' => 'Different123',
        ])->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    public function test_citizen_can_login(): void
    {
        User::factory()->create([
            'email' => 'citizen@example.test',
            'password' => 'SecurePass123',
        ]);

        $this->post('/login', [
            'email' => 'citizen@example.test',
            'password' => 'SecurePass123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_invalid_login_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'citizen@example.test',
            'password' => 'SecurePass123',
        ]);

        $this->post('/login', [
            'email' => 'citizen@example.test',
            'password' => 'Incorrect123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_guests_cannot_access_dashboard(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_citizen_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_authenticated_citizen_can_view_dashboard(): void
    {
        $user = User::factory()->create([
            'name' => 'Example Citizen',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Example Citizen');
    }

    public function test_login_and_register_render_account_type_options_and_corner_back_arrow(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee(__('citizen.account_types.citizen'))
            ->assertSee(__('citizen.account_types.admin'))
            ->assertSee('value="admin"', false)
            ->assertDontSee('@test', false)
            ->assertSee(__('citizen.account_types.other'))
            ->assertSee('data-corner-back-button', false);

        $this->get('/register')
            ->assertOk()
            ->assertSee(__('citizen.account_types.citizen'))
            ->assertDontSee('value="admin"', false)
            ->assertDontSee('@test', false)
            ->assertSee(__('citizen.account_types.other'))
            ->assertSee('data-corner-back-button', false);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-corner-back-button', false);

        $admin = User::factory()->admin()->create(['email' => 'moderator@test']);
        $this->actingAs($admin)
            ->get(route('admin.moderation.dashboard'))
            ->assertOk()
            ->assertSee('data-corner-back-button', false);
    }

    public function test_public_registration_rejects_admin_for_every_email_domain(): void
    {
        foreach (['admin@example.test', 'sarika@test', 'admin@test.example'] as $email) {
            $this->post('/register', [
                'account_type' => 'admin',
                'name' => 'Public Applicant',
                'email' => $email,
                'password' => 'SecurePass123',
                'password_confirmation' => 'SecurePass123',
            ])->assertSessionHasErrors('account_type');

            $this->assertGuest();
            $this->assertDatabaseMissing('users', ['email' => $email]);
        }
    }

    public function test_public_registration_cannot_set_administrator_privileges(): void
    {
        $this->post('/register', [
            'name' => 'New Citizen',
            'email' => 'citizen@test.example',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
            'is_admin' => true,
        ])->assertRedirect(route('dashboard'));

        $user = User::where('email', 'citizen@test.example')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->isAdmin());
        $this->assertSame('citizen', $user->account_type);
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_existing_admin_can_use_an_ordinary_email_and_must_select_the_correct_role(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'staff@example.org',
            'password' => 'SecurePass123',
            'account_type' => 'citizen',
        ]);
        $credentials = ['email' => $admin->email, 'password' => 'SecurePass123'];

        $this->post('/login', $credentials + ['account_type' => 'citizen'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', $credentials + ['account_type' => 'admin'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_stale_admin_label_cannot_authorize_admin_login(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'account_type' => 'admin',
            'password' => 'SecurePass123',
        ]);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'SecurePass123',
            'account_type' => 'admin',
        ])->assertStatus(422)->assertJsonPath('code', 'AUTH_REQUIRED');

        $this->assertGuest();
    }

    public function test_offline_json_login_without_a_selector_preserves_account_identity(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'password' => 'SecurePass123',
        ]);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'SecurePass123',
        ])->assertOk()->assertJson([
            'authenticated' => true,
            'owner' => (string) $user->id,
            'account_id' => $user->offlineAccountId(),
            'offline_status' => 'ready',
            'role' => 'citizen',
        ]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_other_account_signup_and_admin_role_login_validation(): void
    {
        $this->post('/register', [
            'account_type' => 'other',
            'name' => 'Civic Observer',
            'email' => 'observer@example.test',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ])->assertRedirect(route('dashboard'));

        $observer = User::where('email', 'observer@example.test')->firstOrFail();
        $this->assertFalse($observer->isAdmin());
        $this->assertSame('other', $observer->account_type);

        $this->post('/logout');

        // A valid Other account cannot select Admin on login.
        $this->post('/login', [
            'account_type' => 'admin',
            'email' => 'observer@example.test',
            'password' => 'SecurePass123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        // Non-admin user with @test email cannot sign in via Admin option.
        User::factory()->create([
            'email' => 'fakeadmin@test',
            'password' => 'SecurePass123',
            'is_admin' => false,
        ]);

        $this->post('/login', [
            'account_type' => 'admin',
            'email' => 'fakeadmin@test',
            'password' => 'SecurePass123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        // Valid admin with @test email signs in via Admin option.
        User::factory()->admin()->create([
            'email' => 'realadmin@test',
            'password' => 'SecurePass123',
        ]);

        $this->post('/login', [
            'account_type' => 'admin',
            'email' => 'realadmin@test',
            'password' => 'SecurePass123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticated();
    }
}
