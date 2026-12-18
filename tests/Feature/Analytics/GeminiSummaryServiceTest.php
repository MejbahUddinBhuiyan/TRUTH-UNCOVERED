<?php

namespace Tests\Feature\Analytics;

use App\Services\Analytics\GeminiSummaryService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiSummaryServiceTest extends TestCase
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/test-model:generateContent';

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.gemini.api_key' => 'PRIVATE-FAKE-GEMINI-KEY',
            'services.gemini.model' => 'test-model', 'services.gemini.timeout_seconds' => 12,
            'services.gemini.cache_ttl_seconds' => 300]);
        Http::preventStrayRequests();
    }

    private function payload(string $sentence = 'There are 10 approved public incidents.'): array
    {
        return ['context' => ['division' => 'Dhaka', 'start_month' => '2026-01'],
            'statistics' => ['total' => 10], 'allowed_sentences' => [$sentence]];
    }

    private function response(string $locale, array $sentences): array
    {
        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [[
            'text' => json_encode(['language' => $locale, 'sentences' => $sentences], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]]]]]];
    }

    private function summarize(array $payload, string $locale = 'en'): ?string
    {
        return app(GeminiSummaryService::class)->summarize($payload, $locale);
    }

    public function test_mocked_success_uses_the_server_key_header_and_requested_localized_allowlist(): void
    {
        $options = [];
        Http::fake([self::URL => function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;
            $payload = json_decode($request['contents'][0]['parts'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            $locale = $request['generationConfig']['responseJsonSchema']['properties']['language']['enum'][0];

            return Http::response($this->response($locale, $payload['allowed_sentences']));
        }]);
        foreach (['en' => 'There are 10 approved public incidents.', 'bn' => 'প্রকাশের জন্য অনুমোদিত মোট ঘটনা ১০টি।'] as $locale => $sentence) {
            $this->assertSame($sentence, $this->summarize($this->payload($sentence), $locale));
        }
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === self::URL
            && $request->hasHeader('x-goog-api-key', 'PRIVATE-FAKE-GEMINI-KEY')
            && ! str_contains($request->body(), 'PRIVATE-FAKE-GEMINI-KEY')
            && $request['generationConfig']['responseMimeType'] === 'application/json'
            && ! isset($request['tools']));
        $this->assertSame(12, $options['timeout']);
        $this->assertSame(3, $options['connect_timeout']);
        $this->assertFalse($options['allow_redirects']);
    }

    public function test_success_cache_is_bounded_and_changes_with_payload_language_and_model(): void
    {
        Http::fake(function (Request $request) {
            $payload = json_decode($request['contents'][0]['parts'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
            $locale = $request['generationConfig']['responseJsonSchema']['properties']['language']['enum'][0];

            return Http::response($this->response($locale, $payload['allowed_sentences']));
        });
        $payload = $this->payload();
        $this->assertNotNull($this->summarize($payload));
        $this->assertNotNull($this->summarize($payload));
        Http::assertSentCount(1);
        $payload['statistics']['total'] = 11;
        $payload['allowed_sentences'] = ['There are 11 approved public incidents.'];
        $this->assertSame($payload['allowed_sentences'][0], $this->summarize($payload));
        Http::assertSentCount(2);
        config(['services.gemini.model' => 'another-model']);
        $this->assertNotNull($this->summarize($payload));
        $this->assertNotNull($this->summarize($payload, 'bn'));
        Http::assertSentCount(4);
        $this->travel(301)->seconds();
        $this->assertNotNull($this->summarize($payload, 'bn'));
        Http::assertSentCount(5);
    }

    public function test_missing_configuration_invalid_models_and_absent_facts_make_no_http_requests(): void
    {
        Http::fake();
        foreach ([['api_key' => ''], ['model' => ''], ['model' => '../unsafe?key=private'], ['api_key' => null]] as $configuration) {
            config(['services.gemini.api_key' => 'fake', 'services.gemini.model' => 'test-model']);
            foreach ($configuration as $key => $value) {
                config(['services.gemini.'.$key => $value]);
            }
            $this->assertNull($this->summarize($this->payload()));
        }
        config(['services.gemini.api_key' => 'fake', 'services.gemini.model' => 'test-model']);
        $this->assertNull($this->summarize(['allowed_sentences' => []]));
        $this->assertNull($this->summarize($this->payload(), 'fr'));
        $this->assertNull($this->summarize($this->payload('<script>unsafe</script>')));
        Http::assertNothingSent();
    }

    public function test_timeout_and_quota_fail_closed_without_retrying_or_caching_failures(): void
    {
        $mode = 'timeout';
        Http::fake([self::URL => function () use (&$mode) {
            if ($mode === 'timeout') {
                throw new ConnectionException('Provider error may contain a secret; do not expose it.');
            }
            if ($mode === 'quota') {
                return Http::response(['error' => ['message' => 'PRIVATE-PROVIDER-BODY']], 429);
            }

            return Http::response($this->response('en', $this->payload()['allowed_sentences']));
        }]);
        $this->assertNull($this->summarize($this->payload()));
        $mode = 'quota';
        $this->assertNull($this->summarize($this->payload()));
        Http::assertSentCount(1); // Failed connections have no recorded response pair.
        $mode = 'success';
        $this->assertSame($this->payload()['allowed_sentences'][0], $this->summarize($this->payload()));
        Http::assertSentCount(2);
    }

    public function test_invalid_or_invented_model_output_never_becomes_a_summary(): void
    {
        $next = null;
        Http::fake([self::URL => function () use (&$next) {
            return Http::response($next);
        }]);
        $valid = $this->response('en', $this->payload()['allowed_sentences']);
        $blocked = $valid;
        $blocked['promptFeedback']['blockReason'] = 'SAFETY';
        $truncated = $valid;
        $truncated['candidates'][0]['finishReason'] = 'MAX_TOKENS';
        $tool = $valid;
        $tool['candidates'][0]['content']['parts'] = [['functionCall' => ['name' => 'unexpected']]];
        $extra = ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode([
            'language' => 'en', 'sentences' => $this->payload()['allowed_sentences'], 'invented' => 'extra',
        ])]]]]]];
        foreach (['not json', [], ['candidates' => []], $blocked, $truncated, $tool, $extra,
            $this->response('bn', $this->payload()['allowed_sentences']),
            $this->response('en', []), $this->response('en', ['There are 99999 incidents; allegations are proven.']),
            $this->response('en', ['<img src=x onerror=alert(1)>']),
        ] as $body) {
            $next = $body;
            $this->assertNull($this->summarize($this->payload()));
        }
        $next = $valid;
        $this->assertSame($this->payload()['allowed_sentences'][0], $this->summarize($this->payload()));
        Http::assertSentCount(12);
    }

    public function test_bounded_timeout_and_duplicate_sentence_selection_are_safe(): void
    {
        $options = [];
        config(['services.gemini.timeout_seconds' => 999]);
        Http::fake([self::URL => function (Request $request, array $requestOptions) use (&$options) {
            $options = $requestOptions;

            return Http::response($this->response('en', array_fill(0, 4, $this->payload()['allowed_sentences'][0])));
        }]);
        $this->assertSame($this->payload()['allowed_sentences'][0], $this->summarize($this->payload()));
        $this->assertSame(15, $options['timeout']);
        $this->assertSame(3, $options['connect_timeout']);
    }
}
