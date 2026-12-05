<?php

namespace Tests\Unit\Evidence;

use App\Exceptions\Evidence\DecryptionFailed;
use App\Exceptions\Evidence\MasterKeyMissing;
use App\Services\Evidence\EvidenceKeyring;
use PHPUnit\Framework\TestCase;

class EvidenceKeyringTest extends TestCase
{
    private const UUID = '11111111-2222-4333-8444-555555555555';

    private function keyring(?string $key = null): EvidenceKeyring
    {
        return new EvidenceKeyring($key ?? 'base64:'.base64_encode(random_bytes(32)), 'v1');
    }

    public function test_wrapped_key_unwraps_to_the_same_data_key(): void
    {
        $keyring = $this->keyring();
        $dataKey = $keyring->newDataKey();

        $wrapped = $keyring->wrap($dataKey, self::UUID, 'original');

        $this->assertNotSame($dataKey, base64_decode($wrapped));
        $this->assertSame($dataKey, $keyring->unwrap($wrapped, self::UUID, 'original', 'v1'));
    }

    public function test_wrapped_key_is_bound_to_its_evidence_uuid(): void
    {
        $keyring = $this->keyring();
        $wrapped = $keyring->wrap($keyring->newDataKey(), self::UUID, 'original');

        $this->expectException(DecryptionFailed::class);
        $keyring->unwrap($wrapped, '99999999-2222-4333-8444-555555555555', 'original', 'v1');
    }

    public function test_wrapped_key_is_bound_to_its_purpose(): void
    {
        $keyring = $this->keyring();
        $wrapped = $keyring->wrap($keyring->newDataKey(), self::UUID, 'watermark');

        $this->expectException(DecryptionFailed::class);
        $keyring->unwrap($wrapped, self::UUID, 'original', 'v1');
    }

    public function test_another_master_key_cannot_unwrap(): void
    {
        $wrapped = $this->keyring()->wrap(random_bytes(32), self::UUID, 'original');

        $this->expectException(DecryptionFailed::class);
        $this->keyring()->unwrap($wrapped, self::UUID, 'original', 'v1');
    }

    public function test_missing_master_key_is_refused(): void
    {
        $this->expectException(MasterKeyMissing::class);
        (new EvidenceKeyring('', 'v1'))->wrap(random_bytes(32), self::UUID, 'original');
    }

    public function test_short_master_key_is_refused(): void
    {
        $this->expectException(MasterKeyMissing::class);
        (new EvidenceKeyring(base64_encode('too-short'), 'v1'))->wrap(random_bytes(32), self::UUID, 'original');
    }
}
