<?php

namespace App\Exceptions\Evidence;

/**
 * EVIDENCE_MASTER_KEY is missing or is not a base64-encoded 32-byte key.
 */
class MasterKeyMissing extends EvidenceException
{
    protected int $status = 503;

    protected string $userMessageKey = 'evidence.errors.not_configured';
}
