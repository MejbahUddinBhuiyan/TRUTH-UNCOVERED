<?php

namespace App\Services\Notifications;

/** Sanitized outcome of one Brevo API call. Never carries the API key or raw bodies. */
final class BrevoSendResult
{
    public const ACCEPTED = 'accepted';

    public const RETRY = 'retry';          // temporary error: 5xx or connection refused

    public const RATE_LIMITED = 'rate_limited';

    public const FAILED = 'failed';        // permanent: 4xx other than 429

    public const UNKNOWN = 'unknown';      // timed out after sending: may or may not have been accepted

    public function __construct(
        public readonly string $outcome,
        public readonly ?int $httpStatus = null,
        public readonly ?string $messageId = null,
        public readonly ?string $errorCode = null,
        public readonly ?int $retryAfterSeconds = null,
    ) {}
}
