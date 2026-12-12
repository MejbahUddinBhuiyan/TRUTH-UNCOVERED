<?php

namespace App\Exceptions\Evidence;

/**
 * The database row exists but its ciphertext file is gone.
 */
class StoredFileMissing extends EvidenceException
{
    protected int $status = 410;

    protected string $userMessageKey = 'evidence.errors.missing';
}
