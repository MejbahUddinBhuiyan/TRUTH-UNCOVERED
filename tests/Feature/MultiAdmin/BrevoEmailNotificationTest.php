<?php

namespace Tests\Feature\MultiAdmin;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportStatus;
use App\Jobs\SendEmailNotification;
use App\Models\EmailNotification;
use App\Models\Organization;
use App\Models\Report;
use App\Services\AdminReportVerificationService;
use App\Services\Notifications\BrevoEmailService;
use App\Services\Notifications\BrevoSendResult;
use App\Services\Notifications\EmailContentRenderer;
use App\Services\Notifications\ReportNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class BrevoEmailNotificationTest extends TestCase
{
    use Concerns, RefreshDatabase;

    private const FAKE_KEY = 'xkeysib-TEST-ONLY-NOT-A-REAL-KEY';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'services.brevo.enabled' => true,
            'services.brevo.key' => self::FAKE_KEY,
            'services.brevo.sender_email' => 'no-reply@example.test',
            'services.brevo.sender_name' => 'Truth Uncovered',
            'services.brevo.endpoint' => 'https://api.brevo.com/v3/smtp/email',
        ]);
    }

    private function verify(Report $report, $admin = null): void
    {
        $service = app(AdminReportVerificationService::class);
        $service->transition($report, $admin ?? $this->admin(), ReportStatus::Verified, 'Evidence supports the report.', $service->revision($report));
    }

    public function test_successful_send_uses_documented_request_structure(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<fictional-message@smtp-relay.test>'], 201)]);
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);

        $this->verify($report);

        $notification = EmailNotification::query()->sole();
        $this->assertSame('accepted', $notification->status);
        $this->assertSame('<fictional-message@smtp-relay.test>', $notification->provider_message_id);
        $this->assertSame(1, $notification->attempts);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($citizen, $report): bool {
            $body = $request->data();

            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->method() === 'POST'
                && $request->hasHeader('api-key', self::FAKE_KEY)
                && $body['to'] === [['email' => $citizen->email]]
                && $body['sender'] === ['email' => 'no-reply@example.test', 'name' => 'Truth Uncovered']
                && $body['subject'] === 'An update is available for your report'
                && str_contains($body['htmlContent'], 'View Case Update')
                && str_contains($body['textContent'], 'do not reply to this email')
                // Privacy: no description, title, uuid, full reference or reporter name.
                && ! str_contains($body['htmlContent'], $report->description)
                && ! str_contains($body['htmlContent'], $report->title)
                && ! str_contains($body['htmlContent'].$body['textContent'].$body['subject'], $report->uuid)
                && ! str_contains($body['htmlContent'], (string) $report->reference)
                && ! str_contains($body['htmlContent'], $citizen->name);
        });
    }

    public function test_bangla_preference_produces_bangla_subject_and_template(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'm-1'], 201)]);
        $citizen = $this->citizen();
        $citizen->forceFill(['preferred_locale' => 'bn'])->save();

        $this->verify($this->reportFor($citizen));

        Http::assertSent(fn (Request $request): bool => $request->data()['subject'] === 'আপনার রিপোর্টের একটি হালনাগাদ আছে'
            && str_contains($request->data()['htmlContent'], 'lang="bn"')
            && str_contains($request->data()['htmlContent'], 'কেসের হালনাগাদ দেখুন'));
        $this->assertSame('en', app()->getLocale());
    }

    public function test_language_switch_records_preferred_locale(): void
    {
        $citizen = $this->citizen();
        $this->actingAs($citizen)->post(route('language.update'), ['locale' => 'bn']);
        $this->assertSame('bn', $citizen->fresh()->preferred_locale);
    }

    public function test_disabled_or_unconfigured_brevo_records_skipped_without_http(): void
    {
        Http::fake();
        config(['services.brevo.enabled' => false]);
        $this->verify($this->reportFor($this->citizen()));
        $this->assertSame(['skipped', 'disabled'], [EmailNotification::query()->sole()->status, EmailNotification::query()->sole()->skip_reason]);

        config(['services.brevo.enabled' => true, 'services.brevo.key' => '']);
        $this->verify($this->reportFor($this->citizen()));
        $this->assertSame('not_configured', EmailNotification::query()->latest('id')->first()->skip_reason);
        Http::assertNothingSent();
    }

    /** @return array<string, array{int, array<string, mixed>, string}> */
    public static function permanentFailures(): array
    {
        return [
            'invalid key' => [401, ['code' => 'unauthorized', 'message' => 'Key not found'], 'unauthorized'],
            'unauthorized sender' => [400, ['code' => 'invalid_parameter', 'message' => 'sender not valid'], 'invalid_parameter'],
            'invalid recipient' => [400, ['code' => 'invalid_parameter', 'message' => 'email is not valid'], 'invalid_parameter'],
            'forbidden' => [403, ['code' => 'permission_denied', 'message' => 'IP not authorised'], 'permission_denied'],
            'unexpected body' => [404, ['unexpected' => true], 'http_404'],
        ];
    }

    #[DataProvider('permanentFailures')]
    public function test_permanent_errors_fail_without_retry(int $status, array $body, string $code): void
    {
        Http::fake(['api.brevo.com/*' => Http::response($body, $status)]);
        Queue::fake();
        $this->verify($this->reportFor($this->citizen()));
        $notification = EmailNotification::query()->sole();
        $this->assertSame('queued', $notification->status);

        $job = (new SendEmailNotification($notification->id))->withFakeQueueInteractions();
        $job->handle(app(BrevoEmailService::class), app(EmailContentRenderer::class));

        $job->assertNotReleased();
        $notification->refresh();
        $this->assertSame('failed', $notification->status);
        $this->assertSame($status, $notification->last_http_status);
        $this->assertSame($code, $notification->last_error_code);
        // Raw provider messages are never stored.
        $this->assertStringNotContainsString('Key not found', json_encode($notification->getAttributes()));
    }

    public function test_overlapping_workers_do_not_send_the_same_notification_twice(): void
    {
        Queue::fake();
        $this->verify($this->reportFor($this->citizen()));
        $notification = EmailNotification::query()->sole();
        $calls = 0;
        Http::fake(function () use (&$calls, $notification) {
            if (++$calls === 1) {
                (new SendEmailNotification($notification->id))->handle(app(BrevoEmailService::class), app(EmailContentRenderer::class));
            }

            return Http::response(['messageId' => 'fake-id'], 201);
        });
        (new SendEmailNotification($notification->id))->handle(app(BrevoEmailService::class), app(EmailContentRenderer::class));
        Http::assertSentCount(1);
        $this->assertSame(1, $notification->refresh()->attempts);
        $this->assertSame(EmailNotification::ACCEPTED, $notification->status);
    }

    public function test_demo_notification_never_contacts_provider(): void
    {
        Queue::fake();
        Http::fake();
        $this->verify($this->reportFor($this->citizen()));
        $notification = EmailNotification::query()->sole();
        $notification->forceFill(['is_demo' => true])->save();
        (new SendEmailNotification($notification->id))->handle(app(BrevoEmailService::class), app(EmailContentRenderer::class));
        $this->assertSame(EmailNotification::SKIPPED, $notification->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_rate_limit_respects_reset_header_and_server_errors_retry(): void
    {
        Queue::fake();
        $this->verify($this->reportFor($this->citizen()));
        $notification = EmailNotification::query()->sole();
        $renderer = app(EmailContentRenderer::class);

        Http::fake(['api.brevo.com/*' => Http::sequence()
            ->push(['code' => 'too_many_requests'], 429, ['x-sib-ratelimit-reset' => '45'])
            ->push('', 503)
            ->push(['messageId' => 'after-retry'], 201)]);

        $job = (new SendEmailNotification($notification->id))->withFakeQueueInteractions();
        $job->handle(app(BrevoEmailService::class), $renderer);
        $job->assertReleased(45);
        $this->assertSame('queued', $notification->fresh()->status);

        $job = (new SendEmailNotification($notification->id))->withFakeQueueInteractions();
        $job->handle(app(BrevoEmailService::class), $renderer);
        $job->assertReleased(SendEmailNotification::BACKOFF[1]);

        $job = (new SendEmailNotification($notification->id))->withFakeQueueInteractions();
        $job->handle(app(BrevoEmailService::class), $renderer);
        $this->assertSame('accepted', $notification->fresh()->status);
        $this->assertSame(3, $notification->fresh()->attempts);
    }

    public function test_retries_stop_after_max_attempts(): void
    {
        Queue::fake();
        $this->verify($this->reportFor($this->citizen()));
        $notification = EmailNotification::query()->sole();
        $notification->forceFill(['attempts' => 4])->save();
        Http::fake(['api.brevo.com/*' => Http::response('', 500)]);

        $job = (new SendEmailNotification($notification->id))->withFakeQueueInteractions();
        $job->handle(app(BrevoEmailService::class), app(EmailContentRenderer::class));
        $job->assertNotReleased();
        $this->assertSame('failed', $notification->fresh()->status);
    }

    public function test_timeout_is_delivery_unknown_and_not_resent(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 15001 milliseconds'));
        $this->verify($this->reportFor($this->citizen()));
        $notification = EmailNotification::query()->sole();
        $this->assertSame('delivery_unknown', $notification->status);

        // Running the job again (e.g. a duplicate queue message) sends nothing.
        Http::fake();
        (new SendEmailNotification($notification->id))->handle(app(BrevoEmailService::class), app(EmailContentRenderer::class));
        Http::assertNothingSent();
    }

    public function test_connection_refused_is_retried(): void
    {
        $result = (function () {
            Http::fake(fn () => throw new ConnectionException('Connection refused'));

            return app(BrevoEmailService::class)->send('a@example.test', null, 'S', '<p>x</p>', 'x');
        })();
        $this->assertSame(BrevoSendResult::RETRY, $result->outcome);
    }

    public function test_duplicate_events_and_repeated_jobs_send_once(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'once'], 201)]);
        $report = $this->reportFor($this->citizen());
        $this->verify($report);
        $notification = EmailNotification::query()->sole();

        (new SendEmailNotification($notification->id))->handle(app(BrevoEmailService::class), app(EmailContentRenderer::class));
        app(ReportNotificationService::class)->queue('report.status_changed', $report, ['status' => 'verified'], $notification->dedupe_key);

        $this->assertSame(1, EmailNotification::query()->count());
        Http::assertSentCount(1);
    }

    public function test_rolled_back_decisions_never_queue_email(): void
    {
        Queue::fake();
        $report = $this->reportFor($this->citizen());
        try {
            DB::transaction(function () use ($report): void {
                $this->verify($report);
                throw new RuntimeException('Simulated failure after the decision.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(ReportStatus::UnderReview, $report->fresh()->status);
        $this->assertSame(0, EmailNotification::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_provider_failure_does_not_corrupt_the_decision(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['code' => 'unauthorized'], 401)]);
        $report = $this->reportFor($this->citizen());
        $this->verify($report);
        $this->assertSame(ReportStatus::Verified, $report->fresh()->status);
        $this->assertSame('failed', EmailNotification::query()->sole()->status);
    }

    public function test_evidence_request_and_assignment_events_use_their_own_templates(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
        $admin = $this->admin();
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), [
            'title' => 'Receipt needed', 'instructions' => 'Please provide any available payment receipt.',
            'internal_note' => 'PRIVATE-NOTE-NEVER-EMAILED', 'review_revision' => $this->revision($report),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['report.evidence_requested'], EmailNotification::query()->pluck('event')->all());
        Http::assertSent(fn (Request $request): bool => str_contains($request->data()['htmlContent'], 'requested additional information')
            && ! str_contains($request->data()['htmlContent'], 'PRIVATE-NOTE-NEVER-EMAILED')
            && ! str_contains($request->data()['htmlContent'], 'Receipt needed'));

        $verified = $this->reportFor($citizen, ReportStatus::Verified);
        $organization = Organization::factory()->create(['contact_email' => 'org-private@example.test']);
        $this->post(route('admin.reports.assignments.store', $verified), [
            'organization' => $organization->uuid, 'reason' => 'PRIVATE-ASSIGN-REASON for the fictional case.',
            'assignment_revision' => $this->assignmentRevision($verified),
        ])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request): bool => str_contains($request->data()['htmlContent'], $organization->name)
            && ! str_contains($request->data()['htmlContent'], 'org-private@example.test')
            && ! str_contains($request->data()['htmlContent'], 'PRIVATE-ASSIGN-REASON')
            && $request->data()['to'] === [['email' => $citizen->email]]);
    }

    public function test_anonymous_reports_email_only_the_owner_and_reveal_no_identity(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $report->forceFill(['identity_preference' => IdentityDisplayMode::Anonymous])->save();
        $this->verify($report);

        Http::assertSent(fn (Request $request): bool => $request->data()['to'] === [['email' => $citizen->email]]
            && ! str_contains(json_encode($request->data()), $citizen->name));
    }

    public function test_api_key_never_appears_in_records_pages_or_rendered_content(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['code' => 'unauthorized'], 401)]);
        $admin = $this->admin();
        $this->verify($this->reportFor($this->citizen()), $admin);

        $this->assertStringNotContainsString(self::FAKE_KEY, json_encode(EmailNotification::query()->get()->map->getAttributes()));
        $this->actingAs($admin)->get(route('admin.email-notifications.index'))->assertOk()
            ->assertDontSee(self::FAKE_KEY)->assertSee(__('multi_admin.emails.statuses.failed'));
        $rendered = app(EmailContentRenderer::class)->render(EmailNotification::query()->sole());
        $this->assertStringNotContainsString(self::FAKE_KEY, implode('', $rendered));
    }

    public function test_responding_citizen_triggers_admin_notification(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
        $admin = $this->admin();
        $citizen = $this->citizen();
        $report = $this->reportFor($citizen);
        $this->actingAs($admin)->post(route('admin.reports.evidence-requests.store', $report), [
            'title' => 'Receipt needed', 'instructions' => 'Please provide any available payment receipt.', 'review_revision' => $this->revision($report),
        ]);
        $request = $report->evidenceRequests()->sole();
        $this->actingAs($citizen)->post(route('reports.evidence-requests.respond', [$report, $request]), ['response_text' => 'Uploaded the fictional receipt.', 'version' => 1]);

        $adminMail = EmailNotification::query()->where('event', 'report.evidence_response_received')->sole();
        $this->assertSame($admin->id, $adminMail->user_id);
        $this->assertSame('accepted', $adminMail->status);
    }
}
