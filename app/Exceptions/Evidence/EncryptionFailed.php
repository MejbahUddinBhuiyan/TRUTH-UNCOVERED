<?php

namespace App\Exceptions\Evidence;

/**
 * Encrypting or writing an evidence file failed. Partial output is always removed.
 */
class EncryptionFailed extends EvidenceException
{
    protected int $status = 500;

    protected string $userMessageKey = 'evidence.errors.server';
}
