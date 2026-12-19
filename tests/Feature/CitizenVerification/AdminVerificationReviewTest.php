<?php

namespace Tests\Feature\CitizenVerification;

use App\Enums\CitizenVerificationStatus;
use App\Exceptions\CitizenVerification\VerificationException;
use App\Models\AdminAuditEvent;
use App\Models\CitizenVerificationRequest;
use App\Models\Report;
use App\Models\User;
use App\Notifications\CitizenVerificationStatusChanged;
use App\Services\CitizenVerification\FictionalTestCard;
use App\Services\CitizenVerification\NidImageInspector;
use App\Services\CitizenVerification\VerificationReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\CitizenVerification\Concerns\UsesIdentityVault;
use Tests\TestCase;

class AdminVerificationReviewTest extends TestCase
{
    use RefreshDatabase;
    use UsesIdentityVault;

    private const CHECKLIST = ['readable', 'document_visible', 'suitable', 'consistent', 'no_issue'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityVault();
        Notification::fake();
    }

    private function approvePayload(CitizenVerificationRequest $request): array
    {
        return ['version' => $request->fresh()->version, 'review_confirmed' => '1', 'checklist' => self::CHECKLIST, 'note' => 'Fictional card readable.'];
    }

    public function test_only_administrators_can_open_the_queue(): void
    {
        $this->get(route('admin.citizen-verification.index'))->assertRedirect(route('login'));
        $this->actingAs($this->citizen())->get(route('admin.citizen-verification.index'))->assertForbidden();

        $request = $this->submitFor($this->citizen());

        $this->actingAs($this->admin())->get(route('admin.citizen-verification.index'))
            ->assertOk()
            ->assertSee('Citizen Verification')
            ->assertSee($request->public_reference)
            ->assertDontSee(route('admin.citizen-verification.document', $request), false);
    }

    public function test_queue_filters_by_status_and_search_and_paginates(): void
    {
        $admin = $this->admin();
        $pending = $this->submitFor(User::factory()->create(['name' => 'Fictional Alpha']));
        $review = $this->underReviewFor(User::factory()->create(['name' => 'Fictional Beta']), $admin);

        // Names appear only in queue rows (the activity sidebar shows references only).
        $this->actingAs($admin)->get(route('admin.citizen-verification.index', ['status' => 'under_review']))
            ->assertSee('Fictional Beta')->assertDontSee('Fictional Alpha');
        $this->actingAs($admin)->get(route('admin.citizen-verification.index', ['search' => 'Alpha']))
            ->assertSee('Fictional Alpha')->assertDontSee('Fictional Beta');
        $this->actingAs($admin)->get(route('admin.citizen-verification.index', ['search' => $review->public_reference]))
            ->assertSee('Fictional Beta')->assertDontSee('Fictional Alpha');
        $this->actingAs($admin)->get(route('admin.citizen-verification.index', ['status' => 'bogus']))
            ->assertSessionHasErrors('status');
    }

    public function test_admin_sees_review_page_and_bangla_navigation(): void
    {
        $admin = $this->admin();
        $request = $this->submitFor($this->citizen());

        $this->actingAs($admin)->get(route('admin.citizen-verification.show', $request))
            ->assertOk()->assertSee('Protected identity document')->assertSee('Start review');
        $this->withSession(['locale' => 'bn'])->get(route('admin.citizen-verification.index'))
            ->assertOk()->assertSee('নাগরিক যাচাইকরণ');
    }

    public function test_document_is_served_only_to_admins_with_no_store_headers_and_is_audited(): void
    {
        $admin = $this->admin();
        $citizen = $this->citizen();
        $request = $this->submitFor($citizen);
        $expected = NidImageInspector::fromConfig()->inspect(UploadedFile::fake()->createWithContent('card.png', FictionalTestCard::png()))->bytes;

        $response = $this->actingAs($admin)->get(route('admin.citizen-verification.document', $request));
        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame($expected, $response->getContent());

        $this->assertDatabaseHas('citizen_verification_events', ['verification_request_id' => $request->id, 'event_type' => 'document_viewed', 'actor_user_id' => $admin->id]);
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'citizen_verification.document_viewed', 'subject_id' => $request->uuid, 'actor_id' => $admin->id]);

        $this->actingAs($citizen)->get(route('admin.citizen-verification.document', $request))->assertForbidden();
        $this->actingAs($this->citizen())->get(route('admin.citizen-verification.document', $request))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.citizen-verification.document', $request))->assertRedirect(route('login'));
    }

    public function test_nid_documents_are_not_reachable_through_evidence_routes_or_public_storage(): void
    {
        $request = $this->submitFor($this->citizen());

        $evidenceStatus = $this->actingAs($this->admin())->get('/evidence/'.$request->document->uuid)->status();
        $this->assertContains($evidenceStatus, [403, 404]);
        $this->assertContains($this->get('/storage/'.$request->document->storage_key)->status(), [403, 404]);
        $this->assertContains($this->get('/storage/identity-verification/'.substr($request->document->storage_key, 0, 2).'/'.$request->document->storage_key.'.tuid')->status(), [403, 404]);
        $this->assertStringStartsNotWith(public_path(), $this->cipherPathFor($request));
    }

    public function test_tampered_document_fails_closed(): void
    {
        $request = $this->submitFor($this->citizen());
        $path = $this->cipherPathFor($request);
        $bytes = file_get_contents($path);
        $bytes[80] = chr(ord($bytes[80]) ^ 1);
        file_put_contents($path, $bytes);

        $this->actingAs($this->admin())->get(route('admin.citizen-verification.document', $request))->assertStatus(409);
    }

    public function test_missing_document_file_is_handled_without_leaking_paths(): void
    {
        $request = $this->submitFor($this->citizen());
        unlink($this->cipherPathFor($request));

        $response = $this->actingAs($this->admin())->get(route('admin.citizen-verification.document', $request));
        $response->assertStatus(409);
        $this->assertStringNotContainsString($this->identityRoot, $response->getContent());
    }

    public function test_full_review_approval_grants_badge_and_is_audited(): void
    {
        $admin = $this->admin();
        $citizen = $this->citizen();
        $request = $this->submitFor($citizen);

        $this->actingAs($admin)->post(route('admin.citizen-verification.start-review', $request), ['version' => 0])
            ->assertRedirect(route('admin.citizen-verification.show', $request));
        $this->assertStatus($request, CitizenVerificationStatus::UnderReview);

        $this->actingAs($admin)->post(route('admin.citizen-verification.approve', $request), $this->approvePayload($request))
            ->assertRedirect(route('admin.citizen-verification.show', $request));

        $fresh = $request->fresh();
        $this->assertSame(CitizenVerificationStatus::Approved, $fresh->status);
        $this->assertSame($admin->id, $fresh->reviewed_by);
        $this->assertNull($fresh->active_lock);
        $this->assertTrue($citizen->fresh()->isVerifiedCitizen());
        $this->assertNotNull($fresh->document->retention_until);
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'citizen_verification.approved', 'subject_reference' => $request->public_reference]);
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'citizen_verification.review_started']);
        Notification::assertSentTo($citizen, CitizenVerificationStatusChanged::class);

        $this->actingAs($admin)->get(route('admin.audit.index'))->assertOk()->assertSee('Citizen verification approved');
    }

    public function test_approval_requires_confirmation_and_full_checklist(): void
    {
        $admin = $this->admin();
        $request = $this->underReviewFor($this->citizen(), $admin);

        $this->actingAs($admin)->post(route('admin.citizen-verification.approve', $request), ['version' => $request->version])
            ->assertSessionHasErrors(['review_confirmed', 'checklist']);
        $this->actingAs($admin)->post(route('admin.citizen-verification.approve', $request), ['version' => $request->version, 'review_confirmed' => 1, 'checklist' => ['readable']])
            ->assertSessionHasErrors('checklist');

        $this->assertStatus($request, CitizenVerificationStatus::UnderReview);
    }

    public function test_rejection_requires_reason_and_keeps_internal_note_private(): void
    {
        $admin = $this->admin();
        $citizen = $this->citizen();
        $request = $this->underReviewFor($citizen, $admin);

        $this->actingAs($admin)->post(route('admin.citizen-verification.reject', $request), ['version' => $request->version])
            ->assertSessionHasErrors(['reason', 'citizen_feedback']);

        $this->actingAs($admin)->post(route('admin.citizen-verification.reject', $request), [
            'version' => $request->version,
            'reason' => 'unreadable_image',
            'citizen_feedback' => 'Please submit a clearer image.',
            'internal_note' => 'FICTIONAL-INTERNAL-NOTE',
        ])->assertRedirect();

        $this->assertStatus($request, CitizenVerificationStatus::Rejected);
        $this->assertFalse($citizen->fresh()->isVerifiedCitizen());

        $this->actingAs($citizen)->get(route('citizen.verification.index'))
            ->assertSee('Please submit a clearer image.')
            ->assertSee('The image is unreadable.')
            ->assertDontSee('FICTIONAL-INTERNAL-NOTE');
        Sanctum::actingAs($citizen);
        $this->getJson('/api/v1/citizen/verification')->assertJsonMissingPath('data.current_request.internal_note');
    }

    public function test_invalid_transitions_are_rejected(): void
    {
        $admin = $this->admin();
        $request = $this->submitFor($this->citizen());

        // Pending cannot jump straight to approved.
        $this->actingAs($admin)->post(route('admin.citizen-verification.approve', $request), $this->approvePayload($request))->assertStatus(302)->assertSessionHasErrors('verification');
        $this->assertStatus($request, CitizenVerificationStatus::Pending);

        $this->actingAs($admin)->post(route('admin.citizen-verification.revoke', $request), ['version' => 0, 'reason' => 'Fictional justification text.', 'confirm' => 1])
            ->assertSessionHasErrors('verification');
        $this->assertStatus($request, CitizenVerificationStatus::Pending);
    }

    public function test_stale_form_cannot_overwrite_another_admins_decision(): void
    {
        $first = $this->admin();
        $second = $this->admin();
        $request = $this->underReviewFor($this->citizen(), $first);
        $staleVersion = $request->version;

        $this->actingAs($first)->post(route('admin.citizen-verification.approve', $request), $this->approvePayload($request));
        $this->assertStatus($request, CitizenVerificationStatus::Approved);

        $this->actingAs($second)->post(route('admin.citizen-verification.reject', $request), [
            'version' => $staleVersion, 'reason' => 'other', 'citizen_feedback' => 'Fictional conflicting decision.',
        ])->assertSessionHasErrors('verification');

        $this->actingAs($second)->post(route('admin.citizen-verification.approve', $request), ['version' => $staleVersion] + $this->approvePayload($request))
            ->assertSessionHasErrors('verification');

        $this->assertStatus($request, CitizenVerificationStatus::Approved);
        $this->assertSame(1, AdminAuditEvent::where('action', 'citizen_verification.approved')->count());
    }

    public function test_revocation_removes_badge_but_keeps_reports_and_history(): void
    {
        $admin = $this->admin();
        $citizen = $this->citizen();
        $request = $this->approvedFor($citizen, $admin);
        $report = Report::factory()->submitted()->create(['user_id' => $citizen->id]);

        $this->actingAs($admin)->post(route('admin.citizen-verification.revoke', $request), ['version' => $request->fresh()->version, 'confirm' => 1])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post(route('admin.citizen-verification.revoke', $request), [
            'version' => $request->fresh()->version, 'reason' => 'Fictional justified revocation reason.', 'confirm' => 1,
        ])->assertRedirect();

        $this->assertStatus($request, CitizenVerificationStatus::Revoked);
        $this->assertFalse($citizen->fresh()->isVerifiedCitizen());
        $this->assertNotNull(Report::find($report->id));
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'citizen_verification.revoked']);
        $this->assertSame(4, $request->events()->count(), 'submitted, review_started, approved, revoked');

        // A revoked request is never restored by replaying an old approval.
        $this->actingAs($admin)->post(route('admin.citizen-verification.approve', $request), $this->approvePayload($request))
            ->assertSessionHasErrors('verification');
        $this->assertFalse($citizen->fresh()->isVerifiedCitizen());
    }

    public function test_admin_cannot_review_their_own_request(): void
    {
        $admin = $this->admin();
        $request = CitizenVerificationRequest::factory()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)->get(route('admin.citizen-verification.show', $request))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.citizen-verification.document', $request))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.citizen-verification.start-review', $request), ['version' => 0])->assertForbidden();
    }

    public function test_service_rejects_non_admin_decisions_even_when_called_directly(): void
    {
        $request = $this->underReviewFor($this->citizen(), $this->admin());

        $this->expectException(VerificationException::class);
        app(VerificationReviewService::class)->approve($request, $this->citizen(), $request->version, null);
    }

    public function test_notifications_contain_no_document_details(): void
    {
        $citizen = $this->citizen();
        $request = $this->approvedFor($citizen, $this->admin());

        Notification::assertSentTo($citizen, CitizenVerificationStatusChanged::class, function (CitizenVerificationStatusChanged $notification) use ($citizen, $request): bool {
            $mail = json_encode($notification->toMail($citizen)->toArray());

            return ! str_contains($mail, $request->document->storage_key)
                && ! str_contains($mail, 'NOT VALID ID')
                && str_contains($mail, 'Verified Citizen');
        });
    }
}
