<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardLocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_displays_english_content(): void
    {
        $user = User::factory()->create([
            'name' => 'Example Citizen',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Welcome, Example Citizen')
            ->assertSee('My Account')
            ->assertSee('Reporting workspace')
            ->assertSee('Sign out');
    }

    public function test_dashboard_displays_bangla_content(): void
    {
        $user = User::factory()->create([
            'name' => 'Example Citizen',
        ]);

        $this->actingAs($user)
            ->withSession(['locale' => 'bn'])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('স্বাগতম, Example Citizen')
            ->assertSee('আমার অ্যাকাউন্ট')
            ->assertSee('প্রতিবেদন ব্যবস্থাপনা')
            ->assertSee('লগআউট করুন');
    }

    public function test_dashboard_remains_private(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('login'));
    }
}
