<?php

namespace App\Services\CitizenVerification;

use App\Exceptions\CitizenVerification\VerificationException;
use App\Exceptions\Evidence\DecryptionFailed;
use App\Exceptions\Evidence\MasterKeyMissing;
use App\Models\CitizenVerificationDocument;
use App\Services\Evidence\EvidenceCipher;
use App\Services\Evidence\EvidenceKeyring;
use Throwable;

/**
 * Private, encrypted storage for NID images (Member-3).
 *
 * Reuses the reviewed Evidence Vault crypto classes (libsodium secretstream,
 * XChaCha20-Poly1305, per-file key wrapped by a master key) but in a SEPARATE
 * domain: its own master key (IDENTITY_VERIFICATION_KEY), its own key-wrapping
 * domain string and its own folder. NID documents are therefore never
 * reachable through any evidence route.
 *
 * Files are named by a random 256-bit hex key, never by name, email or NID.
 */
class NidDocumentStorageService
{
    public const DOMAIN = 'truth-uncovered/identity-verification';

    public const PURPOSE = 'nid-image';

    public function __construct(
        private readonly EvidenceKeyring $keyring,
        private readonly EvidenceCipher $cipher,
        private readonly string $root,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            new EvidenceKeyring(
                config('citizen_verification.master_key'),
                (string) config('citizen_verification.key_id', 'id-v1'),
                self::DOMAIN,
            ),
            new EvidenceCipher(65536),
            (string) config('citizen_verification.storage_root'),
        );
    }

    /**
     * Encrypts the sanitized image. Returns the document attributes to save.
     * Throws before anything is written when the key is missing.
     *
     * @return array{storage_key: string, wrapped_key: string, key_id: string, encryption_version: int, sha256: string, file_size: int}
     */
    public function store(SanitizedNidImage $image, string $documentUuid): array
    {
        $storageKey = bin2hex(random_bytes(32));
        $dataKey = $this->keyring->newDataKey();

        try {
            $wrapped = $this->keyring->wrap($dataKey, $documentUuid, self::PURPOSE);
        } catch (MasterKeyMissing) {
            throw VerificationException::unavailable('not_configured');
        }

        $target = $this->pathFor($storageKey);
        $directory = dirname($target);

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw VerificationException::unavailable('storage_failed');
        }

        $partial = $target.'.part';
        $in = fopen('php://memory', 'w+b');
        fwrite($in, $image->bytes);
        rewind($in);
        $out = @fopen($partial, 'xb');

        if ($out === false) {
            fclose($in);

            throw VerificationException::unavailable('storage_failed');
        }

        try {
            $result = $this->cipher->encrypt($in, $out, $dataKey);
        } catch (Throwable) {
            fclose($out);
            @unlink($partial);

            throw VerificationException::unavailable('storage_failed');
        } finally {
            fclose($in);
            sodium_memzero($dataKey);
        }

        fclose($out);

        if (! @rename($partial, $target)) {
            @unlink($partial);

            throw VerificationException::unavailable('storage_failed');
        }

        return [
            'storage_key' => $storageKey,
            'wrapped_key' => $wrapped,
            'key_id' => $this->keyring->keyId(),
            'encryption_version' => EvidenceCipher::VERSION,
            'sha256' => $result['sha256'],
            'file_size' => $result['plain_bytes'],
        ];
    }

    /**
     * Decrypts and authenticates the whole image before returning any byte.
     * A modified, truncated or swapped file fails closed.
     */
    public function read(CitizenVerificationDocument $document): string
    {
        $path = $this->pathFor($document->storage_key);

        if (! is_file($path)) {
            throw VerificationException::conflict('document_missing');
        }

        try {
            $dataKey = $this->keyring->unwrap($document->wrapped_key, $document->uuid, self::PURPOSE, $document->key_id);
        } catch (MasterKeyMissing) {
            throw VerificationException::unavailable('not_configured');
        } catch (DecryptionFailed) {
            throw VerificationException::conflict('document_integrity');
        }

        $in = fopen($path, 'rb');
        $plain = '';

        try {
            $result = $this->cipher->decrypt($in, $dataKey, function (string $chunk) use (&$plain): void {
                $plain .= $chunk;
            });
        } catch (DecryptionFailed) {
            throw VerificationException::conflict('document_integrity');
        } finally {
            fclose($in);
            sodium_memzero($dataKey);
        }

        if (! hash_equals($document->sha256, $result['sha256'])) {
            throw VerificationException::conflict('document_integrity');
        }

        return $plain;
    }

    /**
     * Removes the ciphertext. Returns true when the file is gone afterwards
     * (also when it was already missing), false when deletion failed.
     */
    public function delete(string $storageKey): bool
    {
        $path = $this->pathFor($storageKey);
        @unlink($path.'.part');

        if (! file_exists($path)) {
            return true;
        }

        return @unlink($path) && ! file_exists($path);
    }

    public function exists(string $storageKey): bool
    {
        return is_file($this->pathFor($storageKey));
    }

    public function pathFor(string $storageKey): string
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $storageKey)) {
            throw VerificationException::conflict('document_missing');
        }

        return rtrim($this->root, '/\\').DIRECTORY_SEPARATOR.substr($storageKey, 0, 2)
            .DIRECTORY_SEPARATOR.$storageKey.'.tuid';
    }
}
