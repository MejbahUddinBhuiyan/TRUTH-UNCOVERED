<?php

namespace App\Services\Evidence;

use App\Exceptions\Evidence\DecryptionFailed;
use App\Exceptions\Evidence\MasterKeyMissing;
use SodiumException;

/**
 * Envelope encryption: wraps and unwraps per-file data keys with the master key.
 *
 * Algorithm: XChaCha20-Poly1305 (libsodium AEAD) with a random 192-bit nonce.
 * The associated data binds each wrapped key to one evidence UUID, one key id
 * and one purpose ("original" or "watermark"), so a wrapped key copied onto
 * another row, or swapped between the original and the view copy, fails to
 * unwrap instead of silently decrypting the wrong file.
 *
 * The master key is never stored in MySQL and never reuses APP_KEY.
 */
class EvidenceKeyring
{
    public const DATA_KEY_BYTES = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES;

    private ?string $masterKey = null;

    /**
     * $domain separates key-wrapping contexts. The Identity Verification
     * module (Member-3) reuses this reviewed class with its own master key AND
     * its own domain, so its wrapped keys can never be confused with evidence keys.
     */
    public function __construct(
        private readonly ?string $configuredKey,
        private readonly string $keyId,
        private readonly string $domain = 'truth-uncovered/evidence',
    ) {}

    public static function fromConfig(): self
    {
        return new self(config('evidence.master_key'), (string) config('evidence.key_id', 'v1'));
    }

    public function keyId(): string
    {
        return $this->keyId;
    }

    /**
     * A fresh random data key for exactly one file.
     */
    public function newDataKey(): string
    {
        return sodium_crypto_secretstream_xchacha20poly1305_keygen();
    }

    public function wrap(string $dataKey, string $evidenceUuid, string $purpose): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $dataKey,
            $this->associatedData($evidenceUuid, $purpose, $this->keyId),
            $nonce,
            $this->masterKey()
        );

        return base64_encode($nonce.$cipher);
    }

    public function unwrap(string $wrapped, string $evidenceUuid, string $purpose, string $keyId): string
    {
        if ($keyId !== $this->keyId) {
            // Only one key is active today. A rotation would load older keys here.
            throw new DecryptionFailed('Unknown evidence key id.');
        }

        $raw = base64_decode($wrapped, true);
        $nonceBytes = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

        if ($raw === false || strlen($raw) <= $nonceBytes) {
            throw new DecryptionFailed('Wrapped key is malformed.');
        }

        try {
            $dataKey = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                substr($raw, $nonceBytes),
                $this->associatedData($evidenceUuid, $purpose, $keyId),
                substr($raw, 0, $nonceBytes),
                $this->masterKey()
            );
        } catch (SodiumException) {
            $dataKey = false;
        }

        if ($dataKey === false || strlen($dataKey) !== self::DATA_KEY_BYTES) {
            throw new DecryptionFailed('Wrapped key failed authentication.');
        }

        return $dataKey;
    }

    /**
     * Decodes and validates the master key once per request.
     */
    private function masterKey(): string
    {
        if ($this->masterKey !== null) {
            return $this->masterKey;
        }

        $value = trim((string) $this->configuredKey);

        if (str_starts_with($value, 'base64:')) {
            $value = substr($value, 7);
        }

        $decoded = $value === '' ? false : base64_decode($value, true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            throw new MasterKeyMissing('Master key for '.$this->domain.' is missing or invalid.');
        }

        return $this->masterKey = $decoded;
    }

    private function associatedData(string $evidenceUuid, string $purpose, string $keyId): string
    {
        return $this->domain.'|'.$keyId.'|'.$purpose.'|'.$evidenceUuid;
    }
}
