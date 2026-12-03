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
}
