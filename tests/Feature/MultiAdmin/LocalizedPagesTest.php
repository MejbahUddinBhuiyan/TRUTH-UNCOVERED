<?php

namespace Tests\Feature\MultiAdmin;

use App\Models\Organization;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\MultiAdminDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalizedPagesTest extends TestCase
{
    use Concerns, RefreshDatabase;

    public static function locales(): array
    {
        return ['english' => ['en', 'Organization assignment'], 'bangla' => ['bn', 'সংস্থা নির্ধারণ']];
    }

    #[DataProvider('locales')]
    public function test_workflow_pages_render_in_both_languages(string $locale, string $heading): void
    {
        Http::preventStrayRequests();
        $this->seed(MultiAdminDemoSeeder::class);
        $admin = User::query()->where('email', 'admin-ayesha@example.test')->sole();
        $this->actingAs($admin)->withSession(['locale' => $locale]);

        foreach (Report::query()->where('reference', 'like', 'TU-REP-2026-9100%')->get() as $report) {
            $this->get(route('admin.reports.show', $report))->assertOk()->assertSee($heading);
        }
        $this->get(route('admin.reports.index', ['evidence_request' => 'any_open']))->assertOk();
        $this->get(route('admin.dashboard'))->assertOk()->assertSee(__('multi_admin.dashboard.heading', [], $locale));
        $this->get(route('admin.organizations.index'))->assertOk();
        $this->get(route('admin.organizations.edit', Organization::query()->first()))->assertOk();
        $this->get(route('admin.email-notifications.index'))->assertOk()->assertSee(__('multi_admin.emails.statuses.delivery_unknown', [], $locale));

        $citizen = User::query()->where('email', 'demo-citizen-1@example.test')->sole();
        $this->actingAs($citizen)->withSession(['locale' => $locale]);
        foreach (Report::query()->where('user_id', $citizen->id)->get() as $report) {
            $this->get(route('reports.case', $report))->assertOk()->assertDontSee('Fictional internal note for demo.');
        }
    }
}
