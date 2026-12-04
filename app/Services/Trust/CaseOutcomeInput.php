<?php

namespace App\Services\Trust;

use App\Enums\OutcomeClassification;

/**
 * One eligible, already de-duplicated case handed to the calculator.
 */
final class CaseOutcomeInput
{
    public function __construct(
        public readonly string $caseUuid,
        public readonly OutcomeClassification $outcome,
        public readonly ?int $responseDays = null,
        public readonly ?int $sourceId = null,
    ) {}
}
