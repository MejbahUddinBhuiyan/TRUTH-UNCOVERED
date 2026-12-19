<?php

namespace Tests\Feature\CitizenVerification;

use App\Enums\CitizenVerificationStatus;
use App\Models\CitizenVerificationDocument;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use App\Services\CitizenVerification\VerificationReviewService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Feature\CitizenVerification\Concerns\UsesIdentityVault;
use Tests\TestCase;

class CitizenVerificationRequestTest extends TestCase
{
    use RefreshDatabase;
    use UsesIdentityVault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityVault();
    }

    private function postCard(User $user, array $overrides = [])
    {
        return $this->actingAs($user)
            ->from(route('citizen.verification.create'))
            ->post(route('citizen.verification.store'), array_merge(['nid_image' => $this->card(), 'consent' => '1'], $overrides));
    }

    public function test_guests_cannot_reach_verification_pages(): void
    {
        $this->get(route('citizen.verification.index'))->assertRedirect(route('login'));
        $this->get(route('citizen.verification.create'))->assertRedirect(route('login'));
        $this->post(route('citizen.verification.store'))->assertRedirect(route('login'));
        $this->postJson('/api/v1/citizen/verification')->assertUnauthorized();
    }

    public function test_status_and_request_pages_render_in_english_and_bangla(): void
    {
        $user = $this->citizen();

        $this->actingAs($user)->get(route('citizen.verification.index'))
            ->assertOk()->assertSee('Become a Verified Citizen')->assertSee('Anonymous reporting');
        $this->actingAs($user)->get(route('citizen.verification.create'))
            ->assertOk()->assertSee('Upload NID image')->assertSee('TEST DOCUMENT — NOT VALID ID');

        $this->withSession(['locale' => 'bn'])->get(route('citizen.verification.index'))
            ->assertOk()->assertSee('যাচাইকৃত নাগরিক হোন');
        $this->withSession(['locale' => 'bn'])->get(route('citizen.verification.create'))
            ->assertOk()->assertSee('NID-এর ছবি আপলোড করুন');
    }

    public function test_citizen_can_submit_and_request_stays_pending_and_encrypted(): void
    {
        $user = $this->citizen();

        $this->postCard($user)
            ->assertRedirect(route('citizen.verification.index'))
            ->assertSessionHas('status');

        $request = CitizenVerificationRequest::sole();
        $this->assertSame(CitizenVerificationStatus::Pending, $request->status);
        $this->assertSame($user->id, $request->active_lock);
        $this->assertMatchesRegularExpression('/^TU-VER-\d{6}$/', $request->public_reference);
        $this->assertNotNull($request->consented_at);
        $this->assertFalse($user->fresh()->isVerifiedCitizen(), 'Upload alone must not grant a badge.');

        $document = $request->document;
        $path = $this->cipherPathFor($request);
        $cipher = file_get_contents($path);

        $this->assertStringStartsWith($this->identityRoot, $path);
        $this->assertStringNotContainsString(public_path(), $path);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $document->storage_key);
        $this->assertStringNotContainsString($user->email, $path);
        $this->assertStringStartsWith('TUEV', $cipher);
        $this->assertStringNotContainsString("\x89PNG", $cipher);
        $this->assertStringNotContainsString('NOT VALID ID', $cipher);
        $this->assertCount(1, $this->identityFiles());
        $this->assertDatabaseHas('citizen_verification_events', ['verification_request_id' => $request->id, 'event_type' => 'submitted']);
    }

    public function test_consent_and_image_are_required(): void
    {
        $user = $this->citizen();

        $this->postCard($user, ['consent' => null])->assertSessionHasErrors('consent');
        $this->postCard($user, ['nid_image' => null])->assertSessionHasErrors('nid_image');

        $this->assertSame(0, CitizenVerificationRequest::count());
        $this->assertCount(0, $this->identityFiles());
    }

    public function test_unsupported_and_malicious_files_are_rejected_without_storage(): void
    {
        $user = $this->citizen();

        $this->postCard($user, ['nid_image' => UploadedFile::fake()->createWithContent('id.jpg', '<?php system($_GET[1]);')])
            ->assertSessionHasErrors('nid_image');
        $this->postCard($user, ['nid_image' => UploadedFile::fake()->createWithContent('id.svg', '<svg/>')])
            ->assertSessionHasErrors('nid_image');
        $this->postCard($user, ['nid_image' => UploadedFile::fake()->create('big.png', 6000, 'image/png')])
            ->assertSessionHasErrors('nid_image');

        $this->assertSame(0, CitizenVerificationRequest::count());
        $this->assertCount(0, $this->identityFiles());
    }

    public function test_duplicate_active_requests_are_prevented(): void
    {
        $user = $this->citizen();

        $this->postCard($user)->assertSessionHasNoErrors();
        $this->postCard($user)->assertSessionHasErrors('verification');

        $this->assertSame(1, CitizenVerificationRequest::count());
        $this->assertCount(1, $this->identityFiles());
    }

    public function test_database_unique_lock_blocks_a_concurrent_second_active_request(): void
    {
        $user = $this->citizen();
        CitizenVerificationRequest::factory()->create(['user_id' => $user->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        CitizenVerificationRequest::factory()->create(['user_id' => $user->id]);
    }

    public function test_failed_database_write_leaves_no_orphan_file_and_no_success(): void
    {
        $user = $this->citizen();
        CitizenVerificationDocument::creating(fn () => throw new RuntimeException('Simulated database failure'));

        $this->withoutExceptionHandling();

        try {
            $this->postCard($user);
            $this->fail('Expected failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated database failure', $exception->getMessage());
        }

        $this->assertSame(0, CitizenVerificationRequest::count());
        $this->assertCount(0, $this->identityFiles());
    }

    public function test_missing_encryption_key_fails_safely(): void
    {
        config(['citizen_verification.master_key' => null]);
        $user = $this->citizen();

        $this->actingAs($user)->post(route('citizen.verification.store'), ['nid_image' => $this->card(), 'consent' => '1'])
            ->assertStatus(503);

        $this->assertSame(0, CitizenVerificationRequest::count());
        $this->assertCount(0, $this->identityFiles());
    }

    public function test_image_bytes_never_reach_the_log(): void
    {
        $messages = [];
        Log::listen(function ($message) use (&$messages): void {
            $messages[] = $message->message.json_encode($message->context);
        });

        // A failing upload is the case most likely to be logged.
        config(['citizen_verification.master_key' => null]);
        $this->actingAs($this->citizen())->post(route('citizen.verification.store'), ['nid_image' => $this->card(), 'consent' => '1'])
            ->assertStatus(503);

        $this->assertNotEmpty($messages, 'The 503 failure should be logged, without sensitive data.');

        foreach ($messages as $message) {
            $this->assertStringNotContainsString('NOT VALID ID', $message);
            $this->assertStringNotContainsString($this->identityRoot, $message);
        }
    }

    public function test_citizen_sees_only_their_own_request(): void
    {
        $owner = $this->citizen();
        $other = $this->citizen();
        $request = $this->submitFor($owner);

        $this->actingAs($owner)->get(route('citizen.verification.index'))->assertSee($request->public_reference);
        $this->actingAs($other)->get(route('citizen.verification.index'))->assertDontSee($request->public_reference);
        $this->actingAs($other)->post(route('citizen.verification.cancel', $request))->assertNotFound();
        $this->assertStatus($request, CitizenVerificationStatus::Pending);
    }

    public function test_pending_request_can_be_cancelled_and_image_is_erased(): void
    {
        $user = $this->citizen();
        $request = $this->submitFor($user);
        $path = $this->cipherPathFor($request);

        $this->actingAs($user)->post(route('citizen.verification.cancel', $request))
            ->assertRedirect(route('citizen.verification.index'));

        $this->assertStatus($request, CitizenVerificationStatus::Cancelled);
        $this->assertNull($request->fresh()->active_lock);
        $this->assertFileDoesNotExist($path);
        $this->assertSoftDeleted('citizen_verification_documents', ['verification_request_id' => $request->id]);
    }

    public function test_request_under_review_cannot_be_cancelled(): void
    {
        $user = $this->citizen();
        $request = $this->underReviewFor($user, $this->admin());

        $this->actingAs($user)->post(route('citizen.verification.cancel', $request))->assertForbidden();
        $this->assertStatus($request, CitizenVerificationStatus::UnderReview);
    }

    public function test_rejected_citizen_can_resubmit_and_history_is_kept(): void
    {
        $user = $this->citizen();
        $admin = $this->admin();
        $first = $this->underReviewFor($user, $admin);
        app(VerificationReviewService::class)->reject($first, $admin, $first->version, 'unreadable_image', 'Please submit a clearer image.', 'Blurry.');

        $this->postCard($user)->assertSessionHasNoErrors();

        $this->assertSame(2, CitizenVerificationRequest::where('user_id', $user->id)->count());
        $this->assertStatus($first, CitizenVerificationStatus::Rejected);
    }

    public function test_verified_citizens_and_admins_cannot_open_another_request(): void
    {
        $admin = $this->admin();
        $verified = $this->citizen();
        $this->approvedFor($verified, $admin);

        $this->postCard($verified)->assertSessionHasErrors('verification');
        $this->postCard($admin)->assertSessionHasErrors('verification');
        $this->assertSame(1, CitizenVerificationRequest::count());
    }

    public function test_citizens_cannot_set_their_own_verification_status(): void
    {
        $user = $this->citizen();

        $user->fill(['citizen_verified_at' => now(), 'is_admin' => true])->save();
        $this->assertFalse($user->fresh()->isVerifiedCitizen());

        $this->post('/register', [
            'name' => 'Fictional Sneaky', 'email' => 'sneaky@example.test',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
            'citizen_verified_at' => now()->toDateTimeString(), 'is_verified' => 1,
        ]);
        $this->assertFalse((bool) User::where('email', 'sneaky@example.test')->first()?->isVerifiedCitizen());

        $request = $this->submitFor($user);
        $this->actingAs($user)->post(route('admin.citizen-verification.approve', $request), ['version' => 0, 'review_confirmed' => 1])
            ->assertForbidden();
        $this->assertStatus($request, CitizenVerificationStatus::Pending);
    }

    public function test_api_submit_status_and_cancel(): void
    {
        $user = $this->citizen();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/citizen/verification')->assertOk()->assertJsonPath('data.verified_citizen', false)->assertJsonPath('data.current_request', null);

        $uuid = $this->post('/api/v1/citizen/verification', ['nid_image' => $this->card(), 'consent' => '1'], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.storage_key')
            ->json('data.uuid');

        $this->post('/api/v1/citizen/verification', ['nid_image' => $this->card(), 'consent' => '1'], ['Accept' => 'application/json'])
            ->assertStatus(409);

        $this->postJson("/api/v1/citizen/verification/{$uuid}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }
}
