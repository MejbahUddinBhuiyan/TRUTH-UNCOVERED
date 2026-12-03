<?php

namespace Tests\Feature;

use Tests\TestCase;

class LanguageSwitchTest extends TestCase
{
    public function test_english_is_the_default_language(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('How it works')
            ->assertSee('Sign Up');
    }

    public function test_guest_can_switch_to_bangla(): void
    {
        $this->from('/')
            ->post('/language', [
                'locale' => 'bn',
            ])
            ->assertRedirect('/')
            ->assertSessionHas('locale', 'bn');

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('গোপনীয়তা')
            ->assertSee('প্রকাশিত প্রতিবেদন');
    }

    public function test_invalid_language_is_rejected(): void
    {
        $this->from('/')
            ->post('/language', [
                'locale' => 'invalid',
            ])
            ->assertRedirect('/')
            ->assertSessionHasErrors('locale');
    }

    public function test_language_can_be_switched_back_to_english(): void
    {
        $this->withSession([
            'locale' => 'bn',
        ]);

        $this->from('/')
            ->post('/language', [
                'locale' => 'en',
            ])
            ->assertRedirect('/')
            ->assertSessionHas('locale', 'en');

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Public reports');
    }
}
