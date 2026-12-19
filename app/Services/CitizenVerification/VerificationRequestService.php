<?php

namespace App\Services\CitizenVerification;

use App\Enums\CitizenVerificationStatus;
use App\Exceptions\CitizenVerification\VerificationException;
use App\Models\CitizenVerificationDocument;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Citizen side of the Verified Citizen badge workflow (Member-3).
 *
 * Consistency strategy for submit():
 *   1. validate + sanitize image in memory (nothing written yet)
 *   2. write the encrypted file under a random name
 *   3. one DB transaction: lock the user row, re-check rules, insert request
 *      + document + event
 *   4. if step 3 fails for ANY reason, delete the file from step 2
 * Success is returned only after both the row and the file exist.
 */
class VerificationRequestService
{
    public function __construct(
        private readonly NidImageInspector $inspector,
        private readonly NidDocumentStorageService $storage,
        private readonly VerificationAuditTrail $audit,
    ) {}

    public function inspector(): NidImageInspector
    {
        return $this->inspector;
    }

    public function submit(User $user, UploadedFile $file): CitizenVerificationRequest
    {
        $this->assertEligible($user);

        $image = $this->inspector->inspect($file);
        $documentUuid = (string) Str::uuid();
        $stored = $this->storage->store($image, $documentUuid);

        try {
            return DB::transaction(function () use ($user, $image, $documentUuid, $stored): CitizenVerificationRequest {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->assertEligible($locked);

                $now = now();
                $request = new CitizenVerificationRequest;
                $request->forceFill([
                    'user_id' => $locked->id,
                    'status' => CitizenVerificationStatus::Pending,
                    'active_lock' => $locked->id,
                    'consent_version' => (string) config('citizen_verification.consent_version'),
                    'consented_at' => $now,
                    'submitted_at' => $now,
                ])->save();

                $document = new CitizenVerificationDocument;
                $document->forceFill($stored + [
                    'uuid' => $documentUuid,
                    'verification_request_id' => $request->id,
                    'mime_type' => $image->mimeType,
                    'width' => $image->width,
                    'height' => $image->height,
                    'uploaded_at' => $now,
                ])->save();

                $this->audit->record($request, $locked, 'submitted', null, CitizenVerificationStatus::Pending);

                return $request->fresh();
            });
        } catch (UniqueConstraintViolationException) {
            $this->storage->delete($stored['storage_key']);

            throw VerificationException::conflict('active_request_exists');
        } catch (Throwable $exception) {
            $this->storage->delete($stored['storage_key']);

            throw $exception;
        }
    }

    /**
     * Only a PENDING request can be cancelled by its owner. Once review has
     * started the decision belongs to the reviewer. The document is erased
     * immediately (retention for cancelled requests is 0 days).
     */
    public function cancel(CitizenVerificationRequest $request, User $user): CitizenVerificationRequest
    {
        $result = DB::transaction(function () use ($request, $user): array {
            $locked = CitizenVerificationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->user_id !== $user->id) {
                throw new VerificationException('verification.errors.not_found', 404);
            }

            if (! $locked->status->canMoveTo(CitizenVerificationStatus::Cancelled)) {
                throw VerificationException::conflict('cannot_cancel');
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => CitizenVerificationStatus::Cancelled,
                'active_lock' => null,
                'cancelled_at' => now(),
                'version' => $locked->version + 1,
            ])->save();

            $document = $locked->document;
            $document?->forceFill(['retention_until' => now()])->save();

            $this->audit->record($locked, $user, 'cancelled', $from, CitizenVerificationStatus::Cancelled);

            return [$locked, $document];
        });

        [$locked, $document] = $result;

        // Erase now; if it fails the retention command retries later.
        if ($document !== null && $this->storage->delete($document->storage_key)) {
            $document->delete();
            $this->audit->record($locked, null, 'document_purged', null, null, 'cancelled');
        }

        return $locked->fresh();
    }

    private function assertEligible(User $user): void
    {
        if ($user->isAdmin()) {
            throw VerificationException::conflict('admins_cannot_request');
        }

        if ($user->isVerifiedCitizen()) {
            throw VerificationException::conflict('already_verified');
        }

        $active = CitizenVerificationRequest::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [CitizenVerificationStatus::Pending->value, CitizenVerificationStatus::UnderReview->value])
            ->exists();

        if ($active) {
            throw VerificationException::conflict('active_request_exists');
        }
    }
}
