<?php

namespace Tests\Feature\Admin;

use App\Models\PublicationReview;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicationPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_content_is_not_prefilled_or_shown_in_the_public_preview(): void
    {
        $report = Report::factory()->submitted()->create([
            'status' => 'verified',
            'title' => 'PRIVATE-TITLE-QA',
            'description' => 'PRIVATE-DESCRIPTION-QA',
            'institution_name' => 'PRIVATE-INSTITUTION-QA',
        ]);

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.publication.show', $report))->assertOk();

        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame('', $xpath->query('//*[@id="public-title"]')->item(0)->getAttribute('value'));
        $this->assertSame('', trim($xpath->query('//*[@id="public-summary"]')->item(0)->textContent));
        $preview = $xpath->query('//*[@id="public-preview"]')->item(0)->textContent;
        $this->assertStringNotContainsString('PRIVATE-', $preview);
        $this->assertDatabaseCount('publication_reviews', 0);
    }

    public function test_saved_public_preview_is_escaped_and_localized_in_both_languages(): void
    {
        $report = Report::factory()->submitted()->create(['status' => 'verified', 'description' => 'PRIVATE-DESCRIPTION-QA']);
        $review = new PublicationReview;
        $review->forceFill([
            'report_id' => $report->id,
            'title' => '<script>public title</script>',
            'summary' => '<img src=x onerror=alert(1)> Fictional safe summary.',
            'category' => 'Hazard',
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'institution_name' => 'Fictional Public Office',
            'incident_date' => '2026-11-15',
        ])->save();
        $this->actingAs(User::factory()->admin()->create());

        foreach (['en', 'bn'] as $locale) {
            $this->withSession(['locale' => $locale])
                ->get(route('admin.publication.show', $report))
                ->assertOk()
                ->assertSee(__('admin.publication.preview', [], $locale))
                ->assertSee(__('reports.category_names.Hazard', [], $locale))
                ->assertSee($review->title)
                ->assertDontSee($review->title, false)
                ->assertDontSee($review->summary, false)
                ->assertDontSee('PRIVATE-DESCRIPTION-QA');
        }
    }

    public function test_malformed_array_input_returns_readable_errors_without_breaking_the_form(): void
    {
        $report = Report::factory()->submitted()->create(['status' => 'verified']);
        $this->actingAs(User::factory()->admin()->create())
            ->from(route('admin.publication.show', $report))
            ->followingRedirects()
            ->post(route('admin.publication.update', $report), [
                'action' => 'save_draft',
                'version' => 0,
                'title' => ['unexpected'],
                'summary' => ['unexpected'],
                'category' => ['unexpected'],
                'division' => ['unexpected'],
                'reason' => ['unexpected'],
            ])->assertOk()
            ->assertSee(__('admin.publication.validation.invalid_field'));

        $this->assertDatabaseCount('publication_reviews', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
        $this->assertDatabaseCount('public_case_summaries', 0);
    }
}
