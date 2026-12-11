<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportStatus;
use App\Models\PublicCaseSummary;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use App\Services\AdminReportVerificationService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class VerificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_form_options_match_the_service_for_every_submitted_status(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $service = app(AdminReportVerificationService::class);

        foreach (ReportStatus::cases() as $status) {
            if ($status === ReportStatus::Draft) {
                continue;
            }

            $report = Report::factory()->submitted()->create(['status' => $status]);
            $response = $this->get(route('admin.reports.show', $report))->assertOk();
            $options = $service->availableTransitions($status);
            $this->assertSame($options, $response->viewData('reviewOptions'));

            // Lifecycle actions have their own section and are not verification options.
            preg_match('/<section id="verification-decision".*?<\/section>/s', $response->getContent(), $matches);
            $this->assertNotEmpty($matches);
            $verificationSection = $matches[0];

            foreach (ReportStatus::cases() as $candidate) {
                if (in_array($candidate, $options, true)) {
                    $this->assertStringContainsString('value="'.$candidate->value.'"', $verificationSection);
                } else {
                    $this->assertStringNotContainsString('value="'.$candidate->value.'"', $verificationSection);
                }
            }

            if ($options === []) {
                $this->assertStringNotContainsString('name="note"', $verificationSection);
            } else {
                $this->assertStringContainsString('name="review_revision"', $verificationSection);
                $this->assertStringContainsString('minlength="10"', $verificationSection);
                $this->assertStringContainsString('maxlength="2000"', $verificationSection);
            }
        }
    }

    public function test_verification_page_and_messages_support_both_languages(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['en', 'bn'] as $locale) {
            $report = Report::factory()->submitted()->create();
            $this->withSession(['locale' => $locale])
                ->get(route('admin.reports.show', $report))
                ->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('admin.review.heading', [], $locale))
                ->assertSee(__('admin.review.disclaimer', [], $locale));

            $this->post(route('admin.reports.status', $report), [
                'status' => 'under_review', 'note' => 'short',
            ])->assertSessionHasErrors([
                'note' => __('admin.validation.note_length', [], $locale),
            ]);

            $this->post(route('admin.reports.status', $report), [
                'status' => 'under_review', 'note' => 'A fictional administrative review begins.',
            ])->assertRedirect(route('admin.reports.show', $report))
                ->assertSessionHas('success', __('admin.review.saved', [], $locale));
        }
    }

    public static function invalidReasons(): array
    {
        return [
            'missing' => [null],
            'too short' => ['four'],
            'too long' => [str_repeat('a', 2001)],
            'whitespace' => [str_repeat(' ', 20)],
            'not text' => [['untrusted']],
        ];
    }

    #[DataProvider('invalidReasons')]
    public function test_invalid_reasons_leave_status_and_history_unchanged(mixed $note): void
    {
        $report = Report::factory()->submitted()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.reports.status', $report), [
                'status' => 'under_review', 'note' => $note,
            ])->assertSessionHasErrors('note');

        $this->assertSame(ReportStatus::Submitted, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_full_length_reason_is_stored_without_truncation_and_is_not_published(): void
    {
        $report = Report::factory()->underReview()->create();
        $admin = User::factory()->admin()->create();
        $note = str_repeat('ক', 2000);
        $this->actingAs($admin)->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => $note,
            'user_id' => $admin->id, 'publication_requested' => true,
            'privacy_cleared' => true, 'approval_status' => 'approved',
        ])->assertRedirect(route('admin.reports.show', $report));

        $this->assertSame('text', Schema::getColumnType('report_status_histories', 'note'));
        $history = $report->statusHistories()->firstOrFail();
        $this->assertSame($note, $history->note);
        $this->assertSame($admin->id, $history->changed_by);
        $this->assertNotNull($history->created_at);
        $this->assertSame(ReportStatus::UnderReview, $history->from_status);
        $this->assertSame(ReportStatus::Verified, $history->to_status);
        $this->assertNotSame($admin->id, $report->fresh()->user_id);
        $this->assertSame(0, PublicCaseSummary::query()->count());
    }

    public function test_repeated_submission_cannot_create_duplicate_history(): void
    {
        $report = Report::factory()->underReview()->create();
        $this->actingAs(User::factory()->admin()->create());
        $payload = ['status' => 'rejected', 'note' => 'Fictional information did not meet review requirements.'];
        $this->post(route('admin.reports.status', $report), $payload)->assertRedirect();
        $this->post(route('admin.reports.status', $report), $payload)->assertSessionHasErrors('status');
        $this->assertDatabaseCount('report_status_histories', 1);
        $this->assertSame(ReportStatus::Rejected, $report->fresh()->status);
    }

    public function test_stale_form_is_rejected_even_after_return_to_the_same_status(): void
    {
        $report = Report::factory()->underReview()->create();
        $admin = User::factory()->admin()->create();
        $service = app(AdminReportVerificationService::class);
        $oldRevision = $service->revision($report);
        $service->transition($report, $admin, ReportStatus::NeedsInfo, 'More fictional information is needed.');
        $service->transition($report, $admin, ReportStatus::UnderReview, 'The fictional review has resumed.');

        $this->actingAs($admin)->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'A stale decision must not overwrite newer review.',
            'review_revision' => $oldRevision,
        ])->assertSessionHasErrors('status');

        $this->assertSame(ReportStatus::UnderReview, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 2);

        $this->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'The latest fictional history has now been reviewed.',
            'review_revision' => $service->revision($report),
        ])->assertRedirect();
        $this->assertDatabaseCount('report_status_histories', 3);
    }

    public function test_separate_stale_model_cannot_make_a_newer_decision(): void
    {
        $report = Report::factory()->submitted()->create();
        $stale = $report->fresh();
        $admin = User::factory()->admin()->create();
        $service = app(AdminReportVerificationService::class);
        $service->transition($report, $admin, ReportStatus::UnderReview, 'The first administrator begins review.');

        try {
            $service->transition($stale, $admin, ReportStatus::Verified, 'The stale model must not skip checking updated history.');
            $this->fail('Expected stale review rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertSame(ReportStatus::UnderReview, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 1);
    }

    public function test_omitting_the_revision_cannot_bypass_history_cycle_protection(): void
    {
        $report = Report::factory()->underReview()->create();
        $admin = User::factory()->admin()->create();
        $service = app(AdminReportVerificationService::class);
        $service->transition($report, $admin, ReportStatus::NeedsInfo, 'Additional fictional information is needed.');
        $service->transition($report, $admin, ReportStatus::UnderReview, 'The fictional review has resumed with new history.');

        $this->actingAs($admin)->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'A request without a snapshot must not overwrite new decisions.',
        ])->assertSessionHasErrors('status');
        $this->assertSame(ReportStatus::UnderReview, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 2);

        $this->post(route('admin.reports.status', $report), [
            'status' => 'verified', 'note' => 'The current fictional review history has now been checked.',
            'review_revision' => $service->revision($report),
        ])->assertRedirect(route('admin.reports.show', $report));
        $this->assertDatabaseCount('report_status_histories', 3);
    }

    public function test_status_change_rolls_back_if_history_insertion_fails(): void
    {
        $report = Report::factory()->submitted()->create();
        $admin = User::factory()->admin()->create();
        ReportStatusHistory::creating(function (): void {
            throw new RuntimeException('Simulated history persistence failure.');
        });

        try {
            app(AdminReportVerificationService::class)->transition(
                $report, $admin, ReportStatus::UnderReview, 'A fictional review whose history cannot be saved.'
            );
            $this->fail('Expected history insertion failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated history persistence failure.', $exception->getMessage());
        } finally {
            ReportStatusHistory::flushEventListeners();
        }

        $this->assertSame(ReportStatus::Submitted, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_notes_are_escaped_and_updated_history_is_visible_after_redirect(): void
    {
        $report = Report::factory()->submitted()->create();
        $note = '<script>alert("fictional review")</script>';
        $this->actingAs(User::factory()->admin()->create())
            ->followingRedirects()->post(route('admin.reports.status', $report), [
                'status' => 'under_review', 'note' => $note,
            ])->assertOk()->assertSee($note)->assertDontSee($note, false)
            ->assertSee(ReportStatus::UnderReview->label());
    }

    public function test_missing_decision_and_malformed_revision_are_rejected(): void
    {
        $report = Report::factory()->submitted()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.reports.status', $report), [
                'note' => 'A fictional explanation without a decision.',
            ])->assertSessionHasErrors('status');

        $this->post(route('admin.reports.status', $report), [
            'status' => 'under_review', 'note' => 'A fictional explanation with an invalid snapshot.',
            'review_revision' => ['unexpected'],
        ])->assertSessionHasErrors('review_revision');
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_malformed_reason_redirect_renders_validation_feedback_safely(): void
    {
        $report = Report::factory()->submitted()->create();
        $this->actingAs(User::factory()->admin()->create())
            ->from(route('admin.reports.show', $report))
            ->followingRedirects()->post(route('admin.reports.status', $report), [
                'status' => 'under_review', 'note' => ['unexpected'],
            ])->assertOk()->assertSee(__('admin.validation.note_length'));

        $this->assertSame(ReportStatus::Submitted, $report->fresh()->status);
        $this->assertDatabaseCount('report_status_histories', 0);
    }

    public function test_csrf_is_enforced_when_the_testing_bypass_is_explicitly_disabled(): void
    {
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $report = Report::factory()->submitted()->create();
        $this->actingAs(User::factory()->admin()->create())->withSession(['_token' => 'fictional-session-token']);
        $payload = ['status' => 'under_review', 'note' => 'A fictional decision protected by a CSRF token.'];
        $this->post(route('admin.reports.status', $report), $payload)->assertStatus(419);
        $this->assertDatabaseCount('report_status_histories', 0);

        $this->post(route('admin.reports.status', $report), [
            ...$payload, '_token' => 'fictional-session-token',
        ])->assertRedirect(route('admin.reports.show', $report));
        $this->assertDatabaseCount('report_status_histories', 1);
    }
}
