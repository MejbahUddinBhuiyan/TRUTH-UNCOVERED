<?php

namespace App\Exceptions;

use RuntimeException;

class CivicRewardsException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 409,
        public readonly string $errorCode = 'CIVIC_REWARD_ERROR'
    ) {
        parent::__construct($message, $statusCode);
    }
}
