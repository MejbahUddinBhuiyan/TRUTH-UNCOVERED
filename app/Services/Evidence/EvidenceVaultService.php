<?php

namespace App\Services\Evidence;

use App\Enums\EvidenceAccessAction;
use App\Enums\EvidenceKind;
use App\Exceptions\Evidence\EncryptionFailed;
use App\Exceptions\Evidence\EvidenceRejected;
use App\Exceptions\Evidence\StoredFileMissing;
use App\Models\EvidenceAccessLog;
use App\Models\EvidenceItem;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The only class that reads or writes evidence bytes.
 *
 * Upload:   inspect -> encrypt original (fresh key) -> watermark copy (images,
 *           fresh key) -> wrap both keys with the master key -> save metadata
 *           and a custody log entry in one transaction.
 * Read:     unwrap key -> verify the WHOLE ciphertext -> stream plaintext.
 *           A tampered file is never partially sent (fails closed).
 *
 * Plaintext never touches storage/app: the only plaintext on disk is PHP's
 * own temporary upload file, which PHP deletes at the end of the request.
 */
class EvidenceVaultService
{
    public const PURPOSE_ORIGINAL = 'original';

    public const PURPOSE_WATERMARK = 'watermark';

    public function __construct(
        private readonly EvidenceKeyring $keyring,
        private readonly EvidenceCipher $cipher,
        private readonly FileInspector $inspector,
        private readonly ImageWatermarker $watermarker,
        private readonly string $storageRoot,
        private readonly int $maxItemsPerReport,
        private readonly bool $watermarkEnabled = true,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            EvidenceKeyring::fromConfig(),
            EvidenceCipher::fromConfig(),
            FileInspector::fromConfig(),
            ImageWatermarker::fromConfig(),
            (string) config('evidence.storage_root'),
            (int) config('evidence.max_items_per_report', 20),
            (bool) config('evidence.watermark.enabled', true),
        );
    }

    public function inspector(): FileInspector
    {
        return $this->inspector;
    }

    /**
     * Encrypts and stores one uploaded file for a report.
     *
     * Returns the existing item (wasRecentlyCreated = false) when the same
     * user repeats a request with the same idempotency key.
     */
    public function store(
        Report $report,
        User $uploader,
        UploadedFile $file,
        ?string $description = null,
        ?string $idempotencyKey = null,
        string $channel = 'web',
    ): EvidenceItem {
        if ($idempotencyKey !== null && ($existing = $this->findByIdempotencyKey($uploader, $idempotencyKey))) {
            return $existing;
        }

        if (EvidenceItem::query()->forReport($report)->count() >= $this->maxItemsPerReport) {
            throw new EvidenceRejected('evidence.errors.limit_reached', ['max' => $this->maxItemsPerReport]);
        }

        $inspected = $this->inspector->inspect($file);
        $uuid = (string) Str::uuid();
        $written = [];

        try {
            $storageKey = $this->newStorageKey();
            $dataKey = $this->keyring->newDataKey();
            $written[] = $storageKey;

            $result = $this->encryptFile($inspected->path, $storageKey, $dataKey);

            if ($result['plain_bytes'] !== $inspected->sizeBytes) {
                throw new EncryptionFailed('Upload changed while it was being encrypted.');
            }

            $attributes = [
                'uuid' => $uuid,
                'report_id' => $report->id,
                'uploaded_by' => $uploader->id,
                'original_name' => $inspected->displayName,
                'description' => $this->cleanDescription($description),
                'kind' => $inspected->kind,
                'mime_type' => $inspected->mimeType,
                'extension' => $inspected->extension,
                'size_bytes' => $inspected->sizeBytes,
                'sha256' => $result['sha256'],
                'storage_key' => $storageKey,
                'wrapped_key' => $this->keyring->wrap($dataKey, $uuid, self::PURPOSE_ORIGINAL),
                'key_id' => $this->keyring->keyId(),
                'encryption_version' => EvidenceCipher::VERSION,
                'idempotency_key' => $idempotencyKey,
            ];
            sodium_memzero($dataKey);

            if ($this->watermarkEnabled && $inspected->kind === EvidenceKind::Image) {
                $copy = $this->createWatermarkCopy($inspected->path, $uuid);

                if ($copy !== null) {
                    $written[] = $copy['watermark_storage_key'];
                    $attributes += $copy;
                }
            }

            return DB::transaction(function () use ($attributes, $uploader, $channel): EvidenceItem {
                $item = new EvidenceItem;
                $item->forceFill($attributes)->save();

                $this->log($item, $uploader, EvidenceAccessAction::Uploaded, $channel);

                return $item;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->deleteFiles($written);

            // Two identical requests raced; return the one that won.
            if ($idempotencyKey !== null && ($existing = $this->findByIdempotencyKey($uploader, $idempotencyKey))) {
                return $existing;
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->deleteFiles($written);

            throw $exception;
        }
    }

    /**
     * Streams the decrypted original as a download (owner or admin only;
     * the controller authorizes before calling this).
     */
    public function downloadResponse(EvidenceItem $item, ?User $user, string $channel = 'web'): StreamedResponse
    {
        [$path, $key] = $this->openVariant($item, self::PURPOSE_ORIGINAL);
        $this->log($item, $user, EvidenceAccessAction::Downloaded, $channel);

        return $this->streamResponse($path, $key, $item->mime_type, 'attachment', $item->downloadName(), $item->size_bytes);
    }

    /**
     * Streams the safest viewable version: the watermarked JPEG for images,
     * otherwise the original inline (PDF and video get an on-page overlay).
     */
    public function previewResponse(EvidenceItem $item, ?User $user, string $channel = 'web'): StreamedResponse
    {
        $this->log($item, $user, EvidenceAccessAction::Previewed, $channel);

        if ($item->hasWatermarkCopy()) {
            [$path, $key] = $this->openVariant($item, self::PURPOSE_WATERMARK);

            return $this->streamResponse(
                $path, $key, 'image/jpeg', 'inline',
                'view-'.substr($item->uuid, 0, 8).'.jpg', $item->watermark_size_bytes
            );
        }

        [$path, $key] = $this->openVariant($item, self::PURPOSE_ORIGINAL);

        return $this->streamResponse($path, $key, $item->mime_type, 'inline', $item->downloadName(), $item->size_bytes);
    }

    /**
     * Soft delete: metadata and ciphertext stay for the retention period
     * (see evidence:purge). The custody log records who deleted it.
     */
    public function delete(EvidenceItem $item, User $user, string $channel = 'web'): void
    {
        DB::transaction(function () use ($item, $user, $channel): void {
            // Match submission/upload lock order: report before evidence. The
            // controller's earlier authorization may refer to an obsolete draft.
            $report = Report::query()->whereKey($item->report_id)->lockForUpdate()->firstOrFail();
            $locked = EvidenceItem::query()->whereKey($item->id)
                ->where('report_id', $report->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('report', $report);
            Gate::forUser($user)->authorize('delete', $locked);
            $locked->forceFill(['deleted_by' => $user->id])->save();
            $locked->delete();
            $this->log($locked, $user, EvidenceAccessAction::Deleted, $channel);
        });
    }

    /**
     * Re-reads the ciphertext, checks every authentication tag and compares
     * the plaintext SHA-256 with the value recorded at upload time.
     *
     * @return array{ok: bool, reason: ?string}
     */
    public function verifyIntegrity(EvidenceItem $item, ?User $user = null, string $channel = 'cli'): array
    {
        try {
            [$path, $key] = $this->openVariant($item, self::PURPOSE_ORIGINAL);
            $result = $this->decryptFile($path, $key);
            sodium_memzero($key);

            if (! hash_equals($item->sha256, $result['sha256']) || $result['plain_bytes'] !== $item->size_bytes) {
                return ['ok' => false, 'reason' => 'hash_mismatch'];
            }

            if ($item->hasWatermarkCopy()) {
                [$copyPath, $copyKey] = $this->openVariant($item, self::PURPOSE_WATERMARK);
                $this->decryptFile($copyPath, $copyKey);
                sodium_memzero($copyKey);
            }

            return ['ok' => true, 'reason' => null];
        } catch (StoredFileMissing) {
            return ['ok' => false, 'reason' => 'missing'];
        } catch (Throwable) {
            return ['ok' => false, 'reason' => 'tampered'];
        } finally {
            $this->log($item, $user, EvidenceAccessAction::IntegrityChecked, $channel);
        }
    }

    /**
     * Permanently removes ciphertext and metadata of an already soft-deleted item.
     */
    public function purge(EvidenceItem $item): void
    {
        $this->deleteFiles(array_filter([$item->storage_key, $item->watermark_storage_key]));
        $item->forceDelete();
    }

    public function pathFor(string $storageKey): string
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $storageKey)) {
            throw new StoredFileMissing('Invalid storage key.');
        }

        return rtrim($this->storageRoot, '/\\').DIRECTORY_SEPARATOR
            .substr($storageKey, 0, 2).DIRECTORY_SEPARATOR
            .$storageKey.'.tuev';
    }

    public function log(EvidenceItem $item, ?User $user, EvidenceAccessAction $action, string $channel = 'web'): void
    {
        EvidenceAccessLog::create([
            'evidence_item_id' => $item->id,
            'user_id' => $user?->id,
            'action' => $action,
            'channel' => $channel,
        ]);
    }

    private function findByIdempotencyKey(User $uploader, string $key): ?EvidenceItem
    {
        return EvidenceItem::withTrashed()
            ->where('uploaded_by', $uploader->id)
            ->where('idempotency_key', $key)
            ->first();
    }

    /**
     * @return array{watermark_storage_key: string, watermark_wrapped_key: string, watermark_size_bytes: int}|null
     */
    private function createWatermarkCopy(string $sourcePath, string $uuid): ?array
    {
        try {
            $jpeg = $this->watermarker->watermark(
                $sourcePath,
                'EVIDENCE '.strtoupper(substr($uuid, 0, 8)).'  '.now()->format('Y-m-d')
            );
        } catch (Throwable $exception) {
            Log::warning('Evidence watermark failed; storing original only.', ['uuid' => $uuid, 'error' => $exception::class]);
            $jpeg = null;
        }

        if ($jpeg === null) {
            return null;
        }

        $storageKey = $this->newStorageKey();
        $dataKey = $this->keyring->newDataKey();

        $in = fopen('php://memory', 'w+b');
        fwrite($in, $jpeg);
        rewind($in);

        try {
            $result = $this->encryptStream($in, $storageKey, $dataKey);
        } finally {
            fclose($in);
        }

        $wrapped = $this->keyring->wrap($dataKey, $uuid, self::PURPOSE_WATERMARK);
        sodium_memzero($dataKey);

        return [
            'watermark_storage_key' => $storageKey,
            'watermark_wrapped_key' => $wrapped,
            'watermark_size_bytes' => $result['plain_bytes'],
        ];
    }

    /**
     * @return array{plain_bytes: int, sha256: string}
     */
    private function encryptFile(string $sourcePath, string $storageKey, string $dataKey): array
    {
        $in = fopen($sourcePath, 'rb');

        if ($in === false) {
            throw new EncryptionFailed('Upload is not readable.');
        }

        try {
            return $this->encryptStream($in, $storageKey, $dataKey);
        } finally {
            fclose($in);
        }
    }

    /**
     * Writes to "<key>.part" and renames only after success, so a crash never
     * leaves a half-written file under a real storage key.
     *
     * @param  resource  $in
     * @return array{plain_bytes: int, sha256: string}
     */
    private function encryptStream($in, string $storageKey, string $dataKey): array
    {
        $target = $this->pathFor($storageKey);
        $directory = dirname($target);

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new EncryptionFailed('Vault directory is not writable.');
        }

        $partial = $target.'.part';
        $out = fopen($partial, 'xb');

        if ($out === false) {
            throw new EncryptionFailed('Could not create ciphertext file.');
        }

        try {
            $result = $this->cipher->encrypt($in, $out, $dataKey);
            fflush($out);
        } catch (Throwable $exception) {
            fclose($out);
            @unlink($partial);

            throw $exception;
        }

        fclose($out);

        if (! @rename($partial, $target)) {
            @unlink($partial);

            throw new EncryptionFailed('Could not finalise ciphertext file.');
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: string} [path, data key]
     */
    private function openVariant(EvidenceItem $item, string $purpose): array
    {
        $isCopy = $purpose === self::PURPOSE_WATERMARK;
        $storageKey = (string) ($isCopy ? $item->watermark_storage_key : $item->storage_key);
        $wrapped = (string) ($isCopy ? $item->watermark_wrapped_key : $item->wrapped_key);

        $path = $this->pathFor($storageKey);

        if (! is_file($path)) {
            throw new StoredFileMissing('Ciphertext file is missing.');
        }

        return [$path, $this->keyring->unwrap($wrapped, $item->uuid, $purpose, $item->key_id)];
    }

    /**
     * @return array{plain_bytes: int, sha256: string}
     */
    private function decryptFile(string $path, string $key, ?callable $sink = null): array
    {
        $in = fopen($path, 'rb');

        if ($in === false) {
            throw new StoredFileMissing('Ciphertext file is not readable.');
        }

        try {
            return $this->cipher->decrypt($in, $key, $sink);
        } finally {
            fclose($in);
        }
    }

    private function streamResponse(
        string $path,
        string $key,
        string $mime,
        string $disposition,
        string $filename,
        ?int $length,
    ): StreamedResponse {
        // Fail closed BEFORE any byte is sent: authenticate the entire file first.
        $this->decryptFile($path, $key);

        $response = new StreamedResponse(function () use ($path, $key): void {
            $this->decryptFile($path, $key, function (string $plain): void {
                echo $plain;
                flush();
            });
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);

        if ($length !== null) {
            $response->headers->set('Content-Length', (string) $length);
        }

        return $response;
    }

    /**
     * @param  list<string>|array<int, string>  $storageKeys
     */
    private function deleteFiles(array $storageKeys): void
    {
        foreach ($storageKeys as $storageKey) {
            try {
                $path = $this->pathFor($storageKey);
                @unlink($path);
                @unlink($path.'.part');
            } catch (Throwable) {
                // Nothing to clean up for an invalid key.
            }
        }
    }

    private function newStorageKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function cleanDescription(?string $description): ?string
    {
        $description = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $description));

        return $description === '' ? null : mb_substr($description, 0, 500);
    }
}
