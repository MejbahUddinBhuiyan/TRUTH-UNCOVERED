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
}
