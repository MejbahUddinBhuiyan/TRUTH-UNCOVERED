<?php

namespace Tests\Unit\Evidence;

use App\Exceptions\Evidence\DecryptionFailed;
use App\Services\Evidence\EvidenceCipher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EvidenceCipherTest extends TestCase
{
    private function encrypt(string $plain, string $key, int $chunk = 16): string
    {
        $in = fopen('php://memory', 'w+b');
        fwrite($in, $plain);
        rewind($in);
        $out = fopen('php://memory', 'w+b');

        (new EvidenceCipher($chunk))->encrypt($in, $out, $key);
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * @return array{plain_bytes: int, sha256: string, output: string}
     */
    private function decrypt(string $cipher, string $key, int $chunk = 16): array
    {
        $in = fopen('php://memory', 'w+b');
        fwrite($in, $cipher);
        rewind($in);
        $output = '';

        $result = (new EvidenceCipher($chunk))->decrypt($in, $key, function (string $plain) use (&$output): void {
            $output .= $plain;
        });

        return $result + ['output' => $output];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function plaintexts(): array
    {
        return [
            'empty' => [''],
            'shorter than a chunk' => ['fictional evidence'],
            'exactly one chunk' => [str_repeat('a', 16)],
            'many chunks' => [random_bytes(1000)],
        ];
    }

    #[DataProvider('plaintexts')]
    public function test_round_trip_returns_identical_bytes_and_hash(string $plain): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        $cipher = $this->encrypt($plain, $key);

        $result = $this->decrypt($cipher, $key);

        $this->assertSame($plain, $result['output']);
        $this->assertSame(strlen($plain), $result['plain_bytes']);
        $this->assertSame(hash('sha256', $plain), $result['sha256']);
        $this->assertStringStartsWith('TUEV', $cipher);
    }

    public function test_ciphertext_does_not_contain_plaintext(): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        $plain = str_repeat('SECRET-WITNESS-NAME ', 20);

        $this->assertStringNotContainsString('SECRET-WITNESS-NAME', $this->encrypt($plain, $key));
    }

    public function test_same_file_encrypts_differently_each_time(): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();

        $this->assertNotSame($this->encrypt('same', $key), $this->encrypt('same', $key));
    }

    public function test_flipped_bit_fails_closed(): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        $cipher = $this->encrypt(random_bytes(100), $key);
        $cipher[strlen($cipher) - 5] = chr(ord($cipher[strlen($cipher) - 5]) ^ 1);

        $this->expectException(DecryptionFailed::class);
        $this->decrypt($cipher, $key);
    }

    public function test_truncated_file_fails_closed(): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        $cipher = $this->encrypt(random_bytes(100), $key);

        // Drop the whole final chunk: every remaining chunk is still valid.
        $finalChunkLength = 4 + 4 + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

        $this->expectException(DecryptionFailed::class);
        $this->decrypt(substr($cipher, 0, -$finalChunkLength), $key);
    }

    public function test_trailing_bytes_fail_closed(): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();

        $this->expectException(DecryptionFailed::class);
        $this->decrypt($this->encrypt('data', $key).'X', $key);
    }

    public function test_wrong_key_fails_closed(): void
    {
        $cipher = $this->encrypt('data', sodium_crypto_secretstream_xchacha20poly1305_keygen());

        $this->expectException(DecryptionFailed::class);
        $this->decrypt($cipher, sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    public function test_random_bytes_are_rejected(): void
    {
        $this->expectException(DecryptionFailed::class);
        $this->decrypt(random_bytes(200), sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }
}
