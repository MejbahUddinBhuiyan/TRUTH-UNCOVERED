<?php

namespace Tests\Feature\Reports;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportMapPickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_and_edit_pages_render_map_picker_bilingually_and_translations_match(): void
    {
        $en = Arr::dot(require lang_path('en/report_making.php'));
        $bn = Arr::dot(require lang_path('bn/report_making.php'));
        $this->assertSame(array_keys($en), array_keys($bn));

        $citizen = User::factory()->create();

        $this->actingAs($citizen)
            ->get(route('reports.create'))
            ->assertOk()
            ->assertSee('data-report-map-picker', false)
            ->assertSee('report-map-picker-config', false)
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee(__('report_making.fields.map_picker', [], 'en'));

        $this->actingAs($citizen)
            ->withSession(['locale' => 'bn'])
            ->get(route('reports.create'))
            ->assertOk()
            ->assertSee(__('report_making.fields.map_picker', [], 'bn'));
    }

    public function test_citizen_can_submit_report_with_pinned_map_coordinates_and_edit_draft_coordinates(): void
    {
        $citizen = User::factory()->create();

        // Saving draft with map coordinates only must succeed cleanly.
        $this->actingAs($citizen)
            ->post(route('reports.store'), [
                'action' => 'draft',
                'client_draft_uuid' => (string) Str::uuid(),
                'latitude' => '23.798500',
                'longitude' => '90.405200',
            ])
            ->assertRedirect();

        $draft = Report::query()->where('user_id', $citizen->getKey())->firstOrFail();
        $this->assertEqualsWithDelta(23.7985, (float) $draft->latitude, 0.0001);
        $this->assertEqualsWithDelta(90.4052, (float) $draft->longitude, 0.0001);

        // Edit page preloads saved coordinates.
        $this->actingAs($citizen)
            ->get(route('reports.edit', $draft))
            ->assertOk()
            ->assertSee('23.798500')
            ->assertSee('90.405200');

        // Updating and submitting persists updated coordinates and displays them on private report details.
        $this->actingAs($citizen)
            ->patch(route('reports.update', $draft), [
                'action' => 'submit',
                'title' => 'Municipal Counter Delay With Map Pin',
                'category' => 'Corruption',
                'description' => 'Observed recurring irregular fee requests near the municipal service desk.',
                'incident_date' => now()->subDays(2)->format('Y-m-d'),
                'division' => 'Dhaka',
                'district' => 'Dhaka',
                'latitude' => '23.812345',
                'longitude' => '90.419876',
                'identity_preference' => 'anonymous',
            ])
            ->assertRedirect(route('reports.confirmation', $draft));

        $draft->refresh();
        $this->assertEqualsWithDelta(23.812345, (float) $draft->latitude, 0.000001);
        $this->assertEqualsWithDelta(90.419876, (float) $draft->longitude, 0.000001);

        $this->actingAs($citizen)
            ->get(route('reports.show', $draft))
            ->assertOk()
            ->assertSee('23.812345')
            ->assertSee('90.419876');
    }

    public function test_partial_or_out_of_range_coordinates_are_rejected(): void
    {
        $citizen = User::factory()->create();

        $this->actingAs($citizen)
            ->post(route('reports.store'), [
                'action' => 'draft',
                'title' => 'Incomplete coordinate pair test',
                'latitude' => '23.8103',
            ])
            ->assertSessionHasErrors('longitude');

        $this->actingAs($citizen)
            ->post(route('reports.store'), [
                'action' => 'draft',
                'title' => 'Out of range latitude test',
                'latitude' => '120.5',
                'longitude' => '90.4',
            ])
            ->assertSessionHasErrors('latitude');
    }
}
