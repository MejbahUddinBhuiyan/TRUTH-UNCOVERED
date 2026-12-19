<?php

namespace Tests\Feature\Analytics;

use App\Services\Analytics\BribeCalculatorService;
use App\Services\Analytics\IncidentAnalyticsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\TestCase;

class AnalyticsSummaryTest extends TestCase
{
    private const ENDPOINT = '/api/v1/public/analytics/summary';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'cache.default' => 'array',
            'services.gemini.api_key' => 'fake-gemini-key',
            'services.gemini.model' => 'fake-gemini-model',
            'services.gemini.timeout_seconds' => 12,
            'services.gemini.cache_ttl_seconds' => 300,
        ]);
        Http::preventStrayRequests();
    }

    private function incidents(): array
    {
        return [
            'total' => 12,
            'by_category' => [['category' => 'Bribery', 'count' => 12]],
            'by_division' => [['division' => 'Dhaka', 'count' => 12]],
            'by_district' => null,
            'by_month' => [['month' => '2026-01', 'count' => 12]],
        ];
    }

    private function withheldIncidents(): array
    {
        return array_fill_keys(['total', 'by_category', 'by_division', 'by_district', 'by_month'], null);
    }

    private function withheldMoney(): array
    {
        return ['currency' => 'BDT', 'average_amount_bdt' => null, 'eligible_sample_count' => null, 'insufficient_data' => true];
    }

    private function aggregates(array $incidents, ?array $money = null, ?array $filters = null): void
    {
        $this->mock(IncidentAnalyticsService::class, function (MockInterface $mock) use ($incidents, $filters): void {
            $expectation = $mock->shouldReceive('summarize')->andReturn($incidents);
            if ($filters !== null) {
                $expectation->with($filters)->once();
            }
        });
        $money ??= $this->withheldMoney();
        $this->mock(BribeCalculatorService::class, function (MockInterface $mock) use ($money, $filters): void {
            $expectation = $mock->shouldReceive('summarize')->andReturn($money);
            if ($filters !== null) {
                $expectation->with($filters)->once();
            }
        });
    }

    private function fakeSummary(): void
    {
        Http::fake(function (Request $request) {
            $payload = json_decode($request['contents'][0]['parts'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            $language = $request['generationConfig']['responseJsonSchema']['properties']['language']['enum'][0];

            return Http::response(['candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => json_encode([
                    'language' => $language, 'sentences' => [$payload['allowed_sentences'][0]],
                ], JSON_THROW_ON_ERROR)]]],
            ]]]);
        });
    }

    public function test_summary_recomputes_trusted_figures_and_only_sends_whitelisted_aggregates_and_coarse_context(): void
    {
        $filters = [
            'category' => 'Bribery', 'division' => 'Dhaka', 'district' => 'Dhaka',
            'start_date' => '2026-01-12', 'end_date' => '2026-02-21',
        ];
        $incidents = $this->incidents();
        $incidents['reports'] = [['reference' => 'PRIVATE-REFERENCE', 'reporter_name' => 'PRIVATE-IDENTITY']];
        $incidents['by_category'][0]['private_notes'] = 'PRIVATE-NOTES';
        $incidents['suppressed_districts'] = [['location' => 'PRIVATE-EXACT-LOCATION', 'count' => 1]];
        $money = [
            'currency' => 'BDT', 'average_amount_bdt' => '1250.50',
            'eligible_sample_count' => 5, 'insufficient_data' => false,
            'individual_amounts' => ['98765.43'], 'evidence' => 'PRIVATE-EVIDENCE',
        ];
        $this->aggregates($incidents, $money, $filters);
        $this->fakeSummary();

        $response = $this->postJson(self::ENDPOINT, [
            ...$filters, 'language' => 'en', 'prompt' => 'FORGED-PROMPT',
            'statistics' => ['total' => 888888], 'private_notes' => 'CLIENT-PRIVATE-NOTES',
            'bribe_amount' => '99999.99',
        ])->assertOk()->assertJsonPath('data.status', 'available')->assertJsonPath('data.language', 'en');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertDontSee('fake-gemini-key');

        Http::assertSent(function (Request $request): bool {
            $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/fake-gemini-model:generateContent', $request->url());
            $this->assertTrue($request->hasHeader('x-goog-api-key', 'fake-gemini-key'));
            $payload = json_decode($request['contents'][0]['parts'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            $this->assertEqualsCanonicalizing(['context', 'statistics', 'allowed_sentences'], array_keys($payload));
            $this->assertSame([
                'category' => 'Bribery', 'division' => 'Dhaka', 'district' => 'Dhaka',
                'start_month' => '2026-01', 'end_month' => '2026-02',
            ], $payload['context']);
            $this->assertSame(12, $payload['statistics']['total']);
            $this->assertSame('1250.50', $payload['statistics']['bribe_average']['average_amount_bdt']);
            $this->assertSame(5, $payload['statistics']['bribe_average']['eligible_sample_count']);
            $this->assertArrayNotHasKey('by_district', $payload['statistics']);
            $serialized = json_encode($request->data(), JSON_THROW_ON_ERROR);
            foreach (['PRIVATE-', 'CLIENT-', 'FORGED-', '98765.43', '99999.99', '888888', '2026-01-12', '2026-02-21', 'fake-gemini-key'] as $private) {
                $this->assertStringNotContainsString($private, $serialized);
            }

            return true;
        });
        Http::assertSentCount(1);
    }

    public function test_selected_english_and_bangla_only_return_preapproved_localized_sentences(): void
    {
        $this->aggregates($this->incidents());
        $this->fakeSummary();
        foreach (['en', 'bn'] as $language) {
            $summary = $this->postJson(self::ENDPOINT, ['language' => $language])->assertOk()
                ->assertJsonPath('data.language', $language)->json('data.summary');
            $this->assertIsString($summary);
            $this->assertNotSame('', $summary);
            $this->assertSame($language === 'bn' ? 1 : 0, preg_match('/[\x{0980}-\x{09ff}]/u', $summary));
        }
        Http::assertSentCount(2);
    }

    public function test_fully_suppressed_figures_do_not_trigger_http_or_accept_browser_supplied_statistics(): void
    {
        $money = [...$this->withheldMoney(), 'average_amount_bdt' => '98765.43', 'eligible_sample_count' => 1];
        $this->aggregates($this->withheldIncidents(), $money, []);
        $this->fakeSummary();

        $this->postJson(self::ENDPOINT, ['language' => 'en', 'statistics' => ['total' => 1000]])
            ->assertStatus(503)->assertJsonPath('data.status', 'unavailable')->assertJsonPath('data.summary', null);
        Http::assertNothingSent();
    }

    public function test_cached_success_is_not_reused_after_current_aggregate_authorization_or_suppression_changes(): void
    {
        $this->mock(IncidentAnalyticsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('summarize')->with([])->times(3)
                ->andReturn($this->incidents(), $this->incidents(), $this->withheldIncidents());
        });
        $this->mock(BribeCalculatorService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('summarize')->with([])->times(3)->andReturn($this->withheldMoney());
        });
        $this->fakeSummary();

        $first = $this->postJson(self::ENDPOINT, ['language' => 'en'])->assertOk()->json('data.summary');
        $this->postJson(self::ENDPOINT, ['language' => 'en'])->assertOk()->assertJsonPath('data.summary', $first);
        Http::assertSentCount(1);
        $this->postJson(self::ENDPOINT, ['language' => 'en'])->assertStatus(503)->assertJsonPath('data.summary', null);
        Http::assertSentCount(1);
    }

    public function test_missing_key_or_model_returns_unavailable_without_reading_reports_or_sending_http(): void
    {
        $this->mock(IncidentAnalyticsService::class)->shouldNotReceive('summarize');
        $this->mock(BribeCalculatorService::class)->shouldNotReceive('summarize');
        $this->fakeSummary();

        config(['services.gemini.api_key' => '']);
        $this->postJson(self::ENDPOINT, ['language' => 'en'])->assertStatus(503)->assertJsonPath('data.summary', null);
        config(['services.gemini.api_key' => 'fake-gemini-key', 'services.gemini.model' => '']);
        $this->postJson(self::ENDPOINT, ['language' => 'en'])->assertStatus(503)->assertJsonPath('data.summary', null);
        Http::assertNothingSent();
    }

    public function test_invalid_language_locations_and_non_scalar_dates_are_rejected_before_generation(): void
    {
        $this->mock(IncidentAnalyticsService::class)->shouldNotReceive('summarize');
        $this->mock(BribeCalculatorService::class)->shouldNotReceive('summarize');
        $this->fakeSummary();
        foreach ([
            [['language' => 'fr'], 'language'],
            [['language' => 'en', 'district' => 'PRIVATE-EXACT-ADDRESS'], 'district'],
            [['language' => 'en', 'start_date' => ['2026-01-01'], 'end_date' => '2026-01-31'], 'start_date'],
        ] as [$input, $field]) {
            $this->postJson(self::ENDPOINT, $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        Http::assertNothingSent();
    }

    public function test_per_ip_and_global_rate_limits_bound_explicit_generation_requests(): void
    {
        config(['services.gemini.api_key' => '']);
        $this->fakeSummary();
        for ($count = 0; $count < 3; $count++) {
            $this->postJson(self::ENDPOINT, ['language' => 'en'])->assertStatus(503);
        }
        $this->postJson(self::ENDPOINT, ['language' => 'en'])->assertTooManyRequests();
        for ($count = 1; $count <= 17; $count++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.$count])
                ->postJson(self::ENDPOINT, ['language' => 'en'])->assertStatus(503);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.254'])
            ->postJson(self::ENDPOINT, ['language' => 'en'])->assertTooManyRequests();
        Http::assertNothingSent();
    }
}
