<?php

namespace App\Exceptions\DuplicateDetection;

use RuntimeException;

/**
 * Failure talking to the FastAPI service. The message is always safe to show
 * to administrators: it contains a code only, never report text or secrets.
 */
class DuplicateServiceException extends RuntimeException
{
    public const UNAVAILABLE = 'AI_UNAVAILABLE';

    public const BAD_RESPONSE = 'AI_BAD_RESPONSE';

    public const AUTH = 'AI_AUTH';

    public const REJECTED = 'AI_REJECTED';

    public const UNKNOWN = 'UNKNOWN';

    public function __construct(public readonly string $errorCode, ?\Throwable $previous = null)
    {
        parent::__construct($errorCode, 0, $previous);
    }
}
