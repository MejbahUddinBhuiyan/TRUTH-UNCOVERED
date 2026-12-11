<?php

namespace Tests\Feature\Admin;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX_ROUTES = [
        'admin.dashboard', 'admin.reports.index', 'admin.evidence.index',
        'admin.publication.index', 'admin.audit.index',
    ];

    public function test_admin_translations_have_equivalent_nonempty_keys(): void
    {
        $english = Arr::dot(require lang_path('en/admin.php'));
        $bangla = Arr::dot(require lang_path('bn/admin.php'));
        $this->assertSame(array_keys($english), array_keys($bangla));
        foreach ([$english, $bangla] as $translations) {
            $invalid = array_keys(array_filter($translations, fn ($value) => ! is_string($value) || trim($value) === ''));
            $this->assertSame([], $invalid, 'Translation values must be nonempty strings.');
        }
    }

    public function test_all_workspace_indexes_protect_roles_and_connect_real_navigation(): void
    {
        foreach (self::INDEX_ROUTES as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create());
        foreach (self::INDEX_ROUTES as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create());
        foreach (['en', 'bn'] as $locale) {
            foreach (self::INDEX_ROUTES as $route) {
                $response = $this->withSession(['locale' => $locale])->get(route($route))
                    ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                    ->assertHeader('Referrer-Policy', 'same-origin')
                    ->assertSee('<html lang="'.$locale.'">', false)
                    ->assertSee(__('admin.common.skip', [], $locale))
                    ->assertDontSee('Coming next')->assertDontSee('admin.nav.');

                foreach (array_merge(self::INDEX_ROUTES, ['trust.admin.index', 'public-reports.index', 'home']) as $target) {
                    $response->assertSee(route($target), false);
                }

                $document = new \DOMDocument;
                @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
                $active = (new \DOMXPath($document))->query('//nav//a[@aria-current="page"]');
                $this->assertSame(1, $active->length);
                $this->assertSame(route($route), $active->item(0)->getAttribute('href'));
            }
        }
    }

    public function test_every_central_route_keeps_server_authorization_and_mutations_are_throttled(): void
    {
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (! str_starts_with($name, 'admin.')) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            $this->assertContains('web', $middleware, $name);
            $this->assertContains('auth', $middleware, $name);
            $this->assertContains('admin', $middleware, $name);
            if (in_array('POST', $route->methods(), true)) {
                $this->assertTrue(collect($middleware)->contains(fn ($value) => str_starts_with($value, 'throttle:')), $name);
            }
        }
    }

    public function test_publication_and_lifecycle_reject_missing_csrf_with_testing_bypass_disabled(): void
    {
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $report = Report::factory()->submitted()->create(['status' => 'verified']);
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('admin.publication.update', $report))->assertStatus(419);
        $this->post(route('admin.reports.lifecycle', $report))->assertStatus(419);
        $this->assertDatabaseCount('publication_reviews', 0);
        $this->assertDatabaseCount('admin_audit_events', 0);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_detail_forms_have_unique_ids_and_connected_labels(): void
    {
        $report = Report::factory()->submitted()->create(['status' => 'verified']);
        $this->actingAs(User::factory()->admin()->create());

        foreach (['admin.reports.show', 'admin.publication.show', 'admin.evidence.show'] as $route) {
            $response = $this->get(route($route, $report))->assertOk();
            $document = new \DOMDocument;
            @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $xpath = new \DOMXPath($document);
            $identifiers = [];
            foreach ($xpath->query('//*[@id]') as $element) {
                $id = $element->getAttribute('id');
                $this->assertNotContains($id, $identifiers, $route);
                $identifiers[] = $id;
            }
            foreach ($xpath->query('//label[@for]') as $label) {
                $this->assertContains($label->getAttribute('for'), $identifiers, $route);
            }
        }
    }
}
