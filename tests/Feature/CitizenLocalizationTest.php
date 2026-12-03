<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitizenLocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_authentication_pages(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('Create your account')
            ->assertSee('Confirm password');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Remember me');
    }

    public function test_bangla_authentication_pages(): void
    {
        $this->withSession(['locale' => 'bn']);

        $this->get('/register')
            ->assertOk()
            ->assertSee('নতুন অ্যাকাউন্ট তৈরি করুন')
            ->assertSee('পূর্ণ নাম')
            ->assertSee('পাসওয়ার্ড নিশ্চিত করুন');

        $this->get('/login')
            ->assertOk()
            ->assertSee('লগইন করুন')
            ->assertSee('আমাকে মনে রাখুন');
    }

    public function test_bangla_registration_validation(): void
    {
        $this->withSession(['locale' => 'bn']);

        $this->from('/register')
            ->post('/register', [
                'name' => '',
                'email' => 'example@example.test',
                'password' => 'SecurePass123',
                'password_confirmation' => 'SecurePass123',
            ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors([
                'name' => 'অনুগ্রহ করে আপনার পূর্ণ নাম লিখুন।',
            ]);

        $this->assertGuest();
    }

    public function test_invalid_login_shows_bangla_error(): void
    {
        User::factory()->create([
            'email' => 'citizen@example.test',
            'password' => 'SecurePass123',
        ]);

        $this->withSession(['locale' => 'bn']);

        $this->from('/login')
            ->post('/login', [
                'email' => 'citizen@example.test',
                'password' => 'Incorrect123',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => 'ইমেইল ঠিকানা অথবা পাসওয়ার্ড সঠিক নয়।',
            ]);

        $this->assertGuest();
    }

    public function test_logout_preserves_bangla_language(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['locale' => 'bn'])
            ->post('/logout')
            ->assertRedirect(route('home'))
            ->assertSessionHas('locale', 'bn');

        $this->assertGuest();

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="bn">', false);
    }
}
