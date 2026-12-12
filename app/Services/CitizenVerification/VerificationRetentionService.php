<?php

namespace App\Services\CitizenVerification;

use App\Models\CitizenVerificationDocument;
use Illuminate\Support\Collection;

/**
 * Erases encrypted NID images whose retention period has ended (Member-3).
 *
 * - Selects only documents with retention_until in the past and no hold.
 * - Documents of pending / under-review requests have no retention_until
 *   and are therefore never selected.
 * - Keeps the request, the decision and the document metadata row
 *   (soft-deleted), so history is preserved.
 * - Idempotent: an erased document is never selected again.
 * - A failed deletion is reported as failed and retried next run.
 * - Touches only identity-verification files, never incident evidence.
 */
class VerificationRetentionService
{
    public function __construct(
        private readonly NidDocumentStorageService $storage,
        private readonly VerificationAuditTrail $audit,
    ) {}

    /**
     * @return Collection<int, CitizenVerificationDocument>
     */
    public function due(): Collection
    {
        return CitizenVerificationDocument::query()
            ->whereNotNull('retention_until')
            ->where('retention_until', '<=', now())
            ->where('retention_hold', false)
            ->with('verificationRequest')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{eligible: int, erased: int, failed: int}
     */
    public function purge(bool $dryRun = false): array
    {
        $documents = $this->due();
        $erased = 0;
        $failed = 0;

        if ($dryRun) {
            return ['eligible' => $documents->count(), 'erased' => 0, 'failed' => 0];
        }

        foreach ($documents as $document) {
            if (! $this->storage->delete($document->storage_key)) {
                $failed++;

                continue;
            }

            $document->delete();
            $erased++;

            $this->audit->record(
                $document->verificationRequest,
                null,
                'document_purged',
                null,
                null,
                'Retention period ended.',
                adminAudit: true,
            );
        }

        return ['eligible' => $documents->count(), 'erased' => $erased, 'failed' => $failed];
    }
}
