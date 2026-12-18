<?php

namespace Tests\Feature\Reports;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Services\PublicReportPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BribeAmountTest extends TestCase
{
    use RefreshDatabase;

    private function submission(array $attributes = []): array
    {
        return [
            'action' => 'submit',
            'title' => 'Fictional community-reported payment',
            'category' => 'Bribery',
            'description' => 'Fictional report describing an unauthorized payment request for a service.',
            'incident_date' => now()->subDay()->toDateString(),
            'division' => 'Dhaka',
            'district' => 'Dhaka',
            'identity_preference' => 'anonymous',
            ...$attributes,
        ];
    }

    public function test_online_submissions_store_exact_optional_bdt_decimals_including_boundaries(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ([['Bribery', '1250.35', '1250.35'], ['Extortion', '9999999999.99', '9999999999.99'], ['Bribery', 750, '750.00'], ['Extortion', '0', '0.00']] as [$category, $input, $expected]) {
            $response = $this->post('/reports', $this->submission(['category' => $category, 'bribe_amount' => $input]));
            $report = Report::latest('id')->firstOrFail();

            $response->assertRedirect(route('reports.confirmation', $report));
            $this->assertSame(ReportStatus::Submitted, $report->status);
            $this->assertSame($expected, $report->bribe_amount);
        }
    }

    public function test_omitted_blank_and_null_amounts_remain_unknown_and_factories_do_not_assign_amounts(): void
    {
        $this->actingAs(User::factory()->create());

        foreach ([[], ['bribe_amount' => ''], ['bribe_amount' => null]] as $attributes) {
            $this->post('/reports', $this->submission($attributes))->assertRedirect();
            $this->assertNull(Report::latest('id')->firstOrFail()->bribe_amount);
        }

        $this->post('/reports', ['action' => 'draft', 'title' => 'Compatible old client draft'])->assertRedirect();
        $this->assertNull(Report::latest('id')->firstOrFail()->bribe_amount);
        $this->assertNull(Report::factory()->draft()->create()->bribe_amount);
        $this->assertNull(Report::factory()->submitted()->create()->bribe_amount);
    }

    public function test_malformed_negative_overprecision_and_out_of_range_values_are_rejected_on_create_and_update(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $draft = Report::factory()->for($user)->draft()->create(['category' => 'Bribery', 'bribe_amount' => '45.25']);

        foreach (['abc', '-1', '+1', '1e2', '1,000', 'BDT 50', '10.999', '10000000000', '10000000000.00', '1.', '.5', ['10'], true, 12.34] as $amount) {
            $this->postJson('/reports', ['action' => 'draft', 'title' => 'Invalid amount draft', 'category' => 'Bribery', 'bribe_amount' => $amount])
                ->assertUnprocessable()->assertJsonValidationErrors('bribe_amount');
            $this->patchJson(route('reports.update', $draft), ['bribe_amount' => $amount])
                ->assertUnprocessable()->assertJsonValidationErrors('bribe_amount');
            $this->assertSame('45.25', $draft->refresh()->bribe_amount);
        }

        $this->assertDatabaseCount('reports', 1);
    }

    public function test_draft_amount_updates_use_the_saved_category_and_preserve_omission_but_allow_explicit_clearing(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $draft = Report::factory()->for($user)->draft()->create(['category' => 'Extortion']);

        $this->patch(route('reports.update', $draft), ['bribe_amount' => '132.45'])->assertRedirect();
        $this->assertSame('132.45', $draft->refresh()->bribe_amount);
        $this->patch(route('reports.update', $draft), ['title' => 'Updated title only'])->assertRedirect();
        $this->assertSame('132.45', $draft->refresh()->bribe_amount);
        $this->patch(route('reports.update', $draft), ['bribe_amount' => null])->assertRedirect();
        $this->assertNull($draft->refresh()->bribe_amount);
        $this->patch(route('reports.update', $draft), ['bribe_amount' => '0.00'])->assertRedirect();
        $this->assertSame('0.00', $draft->refresh()->bribe_amount);
        $this->patch(route('reports.update', $draft), ['bribe_amount' => ''])->assertRedirect();
        $this->assertNull($draft->refresh()->bribe_amount);

        $this->patch(route('reports.update', $draft), ['bribe_amount' => '90.12'])->assertRedirect();
        $this->post(route('reports.submit', $draft))->assertRedirect(route('reports.confirmation', $draft));
        $this->assertSame(ReportStatus::Submitted, $draft->refresh()->status);
        $this->assertSame('90.12', $draft->bribe_amount);
    }

    public function test_amounts_are_restricted_to_relevant_categories_and_category_changes_clear_stale_amounts(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $draft = Report::factory()->for($user)->draft()->create(['category' => 'Bribery', 'bribe_amount' => '100.50']);

        $this->postJson('/reports', ['action' => 'draft', 'title' => 'Unrelated category', 'category' => 'Hazard', 'bribe_amount' => '100'])
            ->assertUnprocessable()->assertJsonValidationErrors('bribe_amount');
        $this->patchJson(route('reports.update', $draft), ['category' => 'Hazard', 'bribe_amount' => '100'])
            ->assertUnprocessable()->assertJsonValidationErrors('bribe_amount');
        $this->assertSame('100.50', $draft->refresh()->bribe_amount);
        $this->patch(route('reports.update', $draft), ['category' => 'Hazard'])->assertRedirect();
        $this->assertNull($draft->refresh()->bribe_amount);
        $this->patchJson(route('reports.update', $draft), ['bribe_amount' => '10'])
            ->assertUnprocessable()->assertJsonValidationErrors('bribe_amount');

        // A saved draft is checked again when it is separately submitted.
        $inconsistent = Report::factory()->for($user)->draft()->create(['category' => 'Hazard', 'bribe_amount' => '5.00']);
        $this->postJson(route('reports.submit', $inconsistent))->assertUnprocessable()->assertJsonValidationErrors('bribe_amount');
        $this->assertSame(ReportStatus::Draft, $inconsistent->refresh()->status);
    }

    public function test_amount_is_hidden_from_generic_and_api_serialization_and_is_not_published(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->for($user)->submitted()->create(['category' => 'Bribery', 'bribe_amount' => '6789.12']);
        $this->assertArrayNotHasKey('bribe_amount', $report->toArray());
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/reports/'.$report->uuid)->assertOk()->assertJsonMissingPath('data.bribe_amount');

        $summary = app(PublicReportPublicationService::class)->sync([
            'reference' => $report->reference, 'approval_status' => 'approved',
            'publication_requested' => true, 'privacy_cleared' => true,
            'title' => 'Fictional approved public summary', 'summary' => 'Reviewed public summary without monetary input.',
            'category' => 'Bribery', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'incident_date' => now()->subDay()->toDateString(), 'bribe_amount' => '6789.12',
        ]);
        $this->assertArrayNotHasKey('bribe_amount', $summary->getAttributes());
        $this->getJson('/api/v1/public/reports/'.$report->reference)->assertOk()->assertJsonMissingPath('data.bribe_amount')
            ->assertDontSee('6789.12');
        $this->getJson('/api/v1/public/analytics/incidents')->assertOk()->assertDontSee('6789.12')->assertDontSee('bribe_amount');
    }

    public function test_online_form_labels_are_bilingual_and_existing_draft_amount_is_editable(): void
    {
        $user = User::factory()->create();
        $draft = Report::factory()->for($user)->draft()->create(['category' => 'Bribery', 'bribe_amount' => '132.45']);

        foreach (['en', 'bn'] as $locale) {
            $this->actingAs($user)->withSession(['locale' => $locale])->get(route('reports.edit', $draft))->assertOk()
                ->assertSee(__('report_making.fields.bribe_amount', [], $locale))
                ->assertSee(__('report_making.fields.bribe_amount_help', [], $locale))
                ->assertSee('name="bribe_amount"', false)->assertSee('value="132.45"', false)
                ->assertDontSee('report_making.fields.bribe_amount');
        }
    }

    public function test_create_and_edit_explain_separately_authorized_aggregate_use_without_changing_optional_amount_guidance(): void
    {
        $user = User::factory()->create();
        $draft = Report::factory()->for($user)->draft()->create(['category' => 'Bribery', 'bribe_amount' => '132.45']);
        $copy = [
            'en' => [
                'label' => 'Bribe or demanded amount (BDT, optional)',
                'format' => 'For bribery or extortion only. Enter taka using English digits, with up to two decimal places (maximum 9999999999.99 BDT). Leave blank if unknown.',
                'disclosure' => 'Your individual amount will never be displayed publicly. It may be included in aggregate statistics only after separate authorization and privacy checks.',
                'outdated' => 'This amount remains private and is not used in public statistics.',
            ],
            'bn' => [
                'label' => 'ঘুষ বা দাবিকৃত টাকার পরিমাণ (টাকা, ঐচ্ছিক)',
                'format' => 'শুধু ঘুষ বা চাঁদাবাজির ক্ষেত্রে। ইংরেজি অঙ্কে টাকার পরিমাণ লিখুন, দশমিকের পরে সর্বোচ্চ দুই অঙ্ক (সর্বোচ্চ 9999999999.99 টাকা)। জানা না থাকলে খালি রাখুন।',
                'disclosure' => 'আপনার দেওয়া টাকার পরিমাণ আলাদাভাবে কখনো প্রকাশ করা হবে না। পৃথক অনুমোদন ও গোপনীয়তা যাচাইয়ের পর এটি সামগ্রিক পরিসংখ্যানে অন্তর্ভুক্ত হতে পারে।',
                'outdated' => 'এই পরিমাণ ব্যক্তিগত থাকবে এবং প্রকাশ্য পরিসংখ্যানে ব্যবহার করা হবে না।',
            ],
        ];

        foreach ($copy as $locale => $expected) {
            foreach ([route('reports.create'), route('reports.edit', $draft)] as $url) {
                $response = $this->actingAs($user)->withSession(['locale' => $locale])->get($url)->assertOk()
                    ->assertSee($expected['label'])->assertSee($expected['format'])
                    ->assertSee($expected['disclosure'])->assertDontSee($expected['outdated'])
                    ->assertSee('name="bribe_amount"', false)->assertSee('inputmode="decimal"', false)
                    ->assertSee('maxlength="13"', false);

                $this->assertDoesNotMatchRegularExpression('/<input\b(?=[^>]*\bname="bribe_amount")(?=[^>]*\brequired\b)[^>]*>/s', $response->getContent());
            }
        }
    }
}
