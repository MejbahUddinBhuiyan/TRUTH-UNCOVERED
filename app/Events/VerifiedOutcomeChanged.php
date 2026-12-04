<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired whenever a case outcome that may affect a trust score is
 * created, changed or deleted.
 *
 * In the group system, the Case Review module should fire this same
 * event when a real case's verification state or outcome changes.
 */
class VerifiedOutcomeChanged
{
    use Dispatchable;

    public function __construct(
        public readonly int $institutionId,
        public readonly string $reason,
        public readonly ?int $triggeredBy = null,
    ) {}
}
