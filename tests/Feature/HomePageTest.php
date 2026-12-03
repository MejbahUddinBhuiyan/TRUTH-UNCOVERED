<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_homepage_displays_truth_uncovered(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Truth Uncovered')
            ->assertSee('Your voice matters.')
            ->assertSee('Your safety comes first.')
            ->assertSee('Privacy from the start');
    }

    public function test_homepage_content_switches_to_bangla(): void
    {
        $this->withSession([
            'locale' => 'bn',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="bn">', false)
            ->assertSee('আপনার কণ্ঠস্বর গুরুত্বপূর্ণ')
            ->assertSee('আপনার নিরাপত্তাই প্রথম')
            ->assertSee('শুরু থেকেই গোপনীয়তা')
            ->assertSee('প্রতিবেদন অনুসন্ধান করুন');
    }

    public function test_homepage_has_a_working_directory_link(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Browse public reports')
            ->assertSee(
                'href="'.route('public-reports.index').'"',
                false
            )
            ->assertDontSee('DEMO VIEW')
            ->assertDontSee('Demo summaries');
    }
}
