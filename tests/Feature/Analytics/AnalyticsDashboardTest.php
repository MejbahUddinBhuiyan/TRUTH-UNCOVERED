<?php

namespace Tests\Feature\Analytics;

use App\Enums\ReportCategory;
use App\Support\TrustDisplay;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsDashboardTest extends TestCase
{
    public function test_guest_dashboard_has_bilingual_controls_and_desktop_and_mobile_navigation(): void
    {
        foreach (['en', 'bn'] as $locale) {
            $response = $this->withSession(['locale' => $locale])->get('/analytics')
                ->assertOk()->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('analytics.heading', [], $locale))
                ->assertSee(__('analytics.total', [], $locale))
                ->assertSee(__('analytics.apply', [], $locale))
                ->assertSee(__('analytics.clear', [], $locale))
                ->assertSee(__('analytics.calculator_heading', [], $locale))
                ->assertSee(__('analytics.calculator_disclaimer', [], $locale))
                ->assertSee(__('analytics.calculator_privacy', [], $locale))
                ->assertSee(__('analytics.ai_heading', [], $locale))
                ->assertSee(__('analytics.ai_generate', [], $locale))
                ->assertSee(__('analytics.ai_description', [], $locale))
                ->assertSee(__('analytics.ai_notice', [], $locale))
                ->assertSee('data-ai-summary', false)
                ->assertSee('data-ai-generate', false)
                ->assertSee('data-ai-status', false)
                ->assertSee('data-ai-text', false)
                ->assertSee('data-bribe-calculator', false)
                ->assertSee('data-bribe-average', false)
                ->assertSee('data-bribe-sample', false)
                ->assertSee('data-bribe-context', false)
                ->assertSee('data-bribe-retry', false)
                ->assertSee('data-analytics-page', false)
                ->assertSee('data-analytics-filters', false)
                ->assertSee('data-analytics-clear', false)
                ->assertSee('data-analytics-retry', false)
                ->assertSee('aria-live="polite"', false)
                ->assertDontSee('analytics.heading')->assertDontSee('analytics.withheld')
                ->assertDontSee('analytics.calculator_')->assertDontSee('analytics.ai_');

            foreach (['division', 'district', 'category', 'start_date', 'end_date'] as $filter) {
                $response->assertSee('name="'.$filter.'"', false);
            }
            foreach (['by_category', 'by_division', 'by_district', 'by_month'] as $series) {
                $response->assertSee('data-analytics-series="'.$series.'"', false)
                    ->assertSee(__('analytics.'.$series, [], $locale));
            }
            foreach (ReportCategory::values() as $category) {
                $response->assertSee('value="'.$category.'"', false);
            }
            $response->assertSee('value="Dhaka"', false)
                ->assertSee(TrustDisplay::division('Dhaka'));
            $this->assertSame(2, substr_count($response->getContent(), 'href="'.route('analytics.index').'"'));
            $this->assertSame(1, substr_count($response->getContent(), 'data-analytics-filters'));
        }
    }

    public function test_translated_client_configuration_uses_public_reference_data_without_database_queries(): void
    {
        config([
            'services.gemini.api_key' => 'PRIVATE-GEMINI-KEY-MUST-NOT-REACH-HTML',
            'services.gemini.model' => 'PRIVATE-MODEL-MUST-NOT-REACH-HTML',
        ]);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $english = require lang_path('en/analytics.php');
        $bangla = require lang_path('bn/analytics.php');
        $this->assertSame(array_keys($english), array_keys($bangla));

        foreach (['en', 'bn'] as $locale) {
            $html = $this->withSession(['locale' => $locale])->get('/analytics')->assertOk()->getContent();
            $this->assertStringNotContainsString('PRIVATE-GEMINI-KEY-MUST-NOT-REACH-HTML', $html);
            $this->assertStringNotContainsString('PRIVATE-MODEL-MUST-NOT-REACH-HTML', $html);
            $this->assertSame(1, preg_match('/<script\b[^>]*id="analytics-config"[^>]*>(.*?)<\/script>/s', $html, $matches));
            $config = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame(url('/api/v1/public/analytics/incidents'), $config['endpoint']);
            $this->assertSame(url('/api/v1/public/analytics/bribe-average'), $config['calculatorEndpoint']);
            $this->assertSame(url('/api/v1/public/analytics/summary'), $config['summaryEndpoint']);
            $this->assertSame($locale, $config['locale']);
            $this->assertSame(__('analytics.withheld', [], $locale), $config['messages']['withheld']);
            $this->assertSame(__('analytics.empty', [], $locale), $config['messages']['empty']);
            $this->assertSame(__('analytics.error', [], $locale), $config['messages']['error']);
            foreach (['calculator_disclaimer', 'calculator_withheld', 'calculator_error', 'calculator_currency', 'ai_ready', 'ai_loading', 'ai_unavailable', 'ai_generated'] as $message) {
                $this->assertSame(__('analytics.'.$message, [], $locale), $config['messages'][$message]);
            }
            $this->assertSame(TrustDisplay::division('Dhaka'), $config['divisionNames']['Dhaka']);
            $this->assertSame(TrustDisplay::district('Gazipur'), $config['districtNames']['Gazipur']);
            $this->assertSame(__('report_making.categories.Hazard', [], $locale), $config['categoryNames']['Hazard']);
            $this->assertSame(config('bangladesh.divisions'), $config['divisions']);
        }
        $this->assertSame([], $queries, 'The dashboard shell must not query reports or other database records.');
    }

    public function test_existing_language_toggle_returns_to_the_filtered_dashboard(): void
    {
        $url = route('analytics.index', ['division' => 'Dhaka', 'category' => 'Hazard']);
        foreach (['bn', 'en'] as $locale) {
            $this->from($url)->post(route('language.update'), ['locale' => $locale])
                ->assertRedirect($url)->assertSessionHas('locale', $locale);
            $this->get($url)->assertOk()->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('analytics.heading', [], $locale));
        }
    }
}
