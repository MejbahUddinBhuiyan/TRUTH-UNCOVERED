<?php

namespace App\Exceptions;

use RuntimeException;

class ModerationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'MODERATION_ERROR'
    ) {
        parent::__construct($message);
    }
}
