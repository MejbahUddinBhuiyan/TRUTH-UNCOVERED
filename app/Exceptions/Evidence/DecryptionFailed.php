<?php

namespace App\Exceptions\Evidence;

/**
 * Authentication of stored ciphertext failed: the file was modified, truncated or
 * wrapped with another key. The vault fails closed and sends nothing.
 */
class DecryptionFailed extends EvidenceException
{
    protected int $status = 409;

    protected string $userMessageKey = 'evidence.errors.integrity';
}
