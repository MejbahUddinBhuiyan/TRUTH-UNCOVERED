<?php

namespace App\Services\CitizenVerification;

/**
 * A validated, re-encoded NID image held in memory (bounded to a few MB).
 * Only this sanitized copy is ever encrypted and stored.
 */
final class SanitizedNidImage
{
    public function __construct(
        public readonly string $bytes,
        public readonly string $mimeType,
        public readonly int $width,
        public readonly int $height,
    ) {}
}
