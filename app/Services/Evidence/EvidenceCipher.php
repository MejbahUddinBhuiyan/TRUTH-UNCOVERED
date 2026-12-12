<?php

namespace App\Services\Evidence;

use App\Exceptions\Evidence\DecryptionFailed;
use App\Exceptions\Evidence\EncryptionFailed;
use SodiumException;

/**
 * Streaming authenticated encryption for evidence files.
 *
 * Uses libsodium's secretstream (XChaCha20-Poly1305). Files are processed in
 * fixed-size chunks, so a 100 MB video needs about 64 KB of memory, unlike
 * Laravel's Crypt facade which loads the whole file into a string.
 *
 * File format (version 1):
 *
 *   "TUEV" | 0x01 | 24-byte stream header | { 4-byte big-endian length | chunk }*
 *
 * Every chunk is authenticated. The last chunk carries the FINAL tag, so a
 * truncated file, reordered chunks, extra trailing bytes or a single flipped
 * bit all fail closed with DecryptionFailed. Nothing here is custom crypto.
 */
class EvidenceCipher
{
    public const VERSION = 1;

    private const MAGIC = 'TUEV';

    private const ABYTES = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

    private const HEADER_BYTES = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;

    public function __construct(
        private readonly int $chunkSize = 65536,
    ) {}

    public static function fromConfig(): self
    {
        return new self((int) config('evidence.chunk_size', 65536));
    }

    /**
     * Encrypts everything readable from $in into $out.
     *
     * @param  resource  $in
     * @param  resource  $out
     * @return array{plain_bytes: int, sha256: string}
     */
    public function encrypt($in, $out, string $dataKey): array
    {
        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($dataKey);

            $this->write($out, self::MAGIC.chr(self::VERSION).$header);

            $hash = hash_init('sha256');
            $total = 0;
            $current = $this->readExactly($in, $this->chunkSize);

            while (true) {
                $next = $current === '' ? '' : $this->readExactly($in, $this->chunkSize);
                $isLast = $next === '';

                hash_update($hash, $current);
                $total += strlen($current);

                $chunk = sodium_crypto_secretstream_xchacha20poly1305_push(
                    $state,
                    $current,
                    '',
                    $isLast
                        ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                        : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE
                );

                $this->write($out, pack('N', strlen($chunk)).$chunk);

                if ($isLast) {
                    break;
                }

                $current = $next;
            }

            sodium_memzero($state);

            return ['plain_bytes' => $total, 'sha256' => hash_final($hash)];
        } catch (SodiumException $exception) {
            throw new EncryptionFailed('Stream encryption failed.', previous: $exception);
        }
    }

    /**
     * Decrypts and authenticates $in. Each verified plaintext chunk is passed to
     * $sink (if given). Throws DecryptionFailed on any tampering or truncation.
     *
     * Callers that send bytes to a browser must run this once without a sink
     * first (see EvidenceVaultService::verify), because a later chunk could
     * still fail after earlier chunks were already sent.
     *
     * @param  resource  $in
     * @param  (callable(string): void)|null  $sink
     * @return array{plain_bytes: int, sha256: string}
     */
    public function decrypt($in, string $dataKey, ?callable $sink = null): array
    {
        $prefix = $this->readExactly($in, strlen(self::MAGIC) + 1 + self::HEADER_BYTES);

        if (strlen($prefix) !== strlen(self::MAGIC) + 1 + self::HEADER_BYTES
            || ! str_starts_with($prefix, self::MAGIC)
            || ord($prefix[strlen(self::MAGIC)]) !== self::VERSION) {
            throw new DecryptionFailed('Not a version 1 evidence ciphertext.');
        }

        try {
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(
                substr($prefix, strlen(self::MAGIC) + 1),
                $dataKey
            );
        } catch (SodiumException $exception) {
            throw new DecryptionFailed('Invalid stream header.', previous: $exception);
        }

        $hash = hash_init('sha256');
        $total = 0;

        while (true) {
            $lengthBytes = $this->readExactly($in, 4);

            if (strlen($lengthBytes) !== 4) {
                throw new DecryptionFailed('Ciphertext is truncated (no final chunk).');
            }

            $length = unpack('N', $lengthBytes)[1];

            if ($length < self::ABYTES || $length > $this->chunkSize + self::ABYTES) {
                throw new DecryptionFailed('Chunk length is out of range.');
            }

            $chunk = $this->readExactly($in, $length);

            if (strlen($chunk) !== $length) {
                throw new DecryptionFailed('Ciphertext is truncated inside a chunk.');
            }

            try {
                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
            } catch (SodiumException) {
                $result = false;
            }

            if ($result === false) {
                throw new DecryptionFailed('Chunk failed authentication.');
            }

            [$plain, $tag] = $result;

            hash_update($hash, $plain);
            $total += strlen($plain);

            if ($sink !== null && $plain !== '') {
                $sink($plain);
            }

            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                if (! feof($in) && fread($in, 1) !== '') {
                    throw new DecryptionFailed('Unexpected bytes after the final chunk.');
                }

                break;
            }
        }

        return ['plain_bytes' => $total, 'sha256' => hash_final($hash)];
    }

    /**
     * @param  resource  $handle
     */
    private function readExactly($handle, int $length): string
    {
        $buffer = '';

        while (strlen($buffer) < $length && ! feof($handle)) {
            $part = fread($handle, $length - strlen($buffer));

            if ($part === false || $part === '') {
                break;
            }

            $buffer .= $part;
        }

        return $buffer;
    }

    /**
     * @param  resource  $handle
     */
    private function write($handle, string $bytes): void
    {
        $written = 0;
        $length = strlen($bytes);

        while ($written < $length) {
            $result = fwrite($handle, substr($bytes, $written));

            if ($result === false || $result === 0) {
                throw new EncryptionFailed('Could not write ciphertext.');
            }

            $written += $result;
        }
    }
}
