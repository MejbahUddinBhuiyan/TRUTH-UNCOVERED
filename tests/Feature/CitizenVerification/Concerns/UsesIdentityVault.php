<?php

namespace Tests\Feature\CitizenVerification\Concerns;

use App\Enums\CitizenVerificationStatus;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use App\Services\CitizenVerification\FictionalTestCard;
use App\Services\CitizenVerification\NidDocumentStorageService;
use App\Services\CitizenVerification\VerificationRequestService;
use App\Services\CitizenVerification\VerificationReviewService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * Each test gets a throw-away identity key and a temporary vault folder, so
 * the REAL encryption and filesystem code runs without touching .env or
 * storage/. All images are fictional cards marked "TEST DOCUMENT — NOT VALID ID".
 */
trait UsesIdentityVault
{
    protected string $identityRoot;

    protected function setUpIdentityVault(): void
    {
        $this->identityRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tu-identity-test-'.bin2hex(random_bytes(6));

        config([
            'citizen_verification.master_key' => 'base64:'.base64_encode(random_bytes(32)),
            'citizen_verification.storage_root' => $this->identityRoot,
        ]);

        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->identityRoot));
    }

    protected function card(string $name = 'card.png', ?string $bytes = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes ?? FictionalTestCard::png());
    }

    protected function jpegCard(string $name = 'card.jpg'): UploadedFile
    {
        $image = imagecreatefromstring(FictionalTestCard::png());
        ob_start();
        imagejpeg($image, null, 90);
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
    }

    protected function citizen(): User
    {
        return User::factory()->create();
    }

    protected function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    protected function submitFor(User $user): CitizenVerificationRequest
    {
        return app(VerificationRequestService::class)->submit($user, $this->card());
    }

    protected function underReviewFor(User $user, User $admin): CitizenVerificationRequest
    {
        $request = $this->submitFor($user);

        return app(VerificationReviewService::class)->startReview($request, $admin, $request->version);
    }

    protected function approvedFor(User $user, User $admin): CitizenVerificationRequest
    {
        $request = $this->underReviewFor($user, $admin);

        return app(VerificationReviewService::class)->approve($request, $admin, $request->version, null);
    }

    protected function identityFiles(): array
    {
        return is_dir($this->identityRoot) ? File::allFiles($this->identityRoot) : [];
    }

    protected function cipherPathFor(CitizenVerificationRequest $request): string
    {
        return app(NidDocumentStorageService::class)->pathFor($request->document->storage_key);
    }

    protected function assertStatus(CitizenVerificationRequest $request, CitizenVerificationStatus $status): void
    {
        $this->assertSame($status, $request->fresh()->status);
    }
}
