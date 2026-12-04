<?php

namespace App\Services\Reports;

use App\Models\Report;
use Carbon\CarbonInterface;

/**
 * Generates unique, sequential, human-readable public-facing report references
 * such as TU-REP-2026-000001.
 *
 * Call inside a database transaction with row/table locking where supported.
 */
class ReportReferenceGenerator
{
    public function nextForYear(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->format('Y');
        $prefix = "TU-REP-{$year}-";

        $latestReference = Report::withTrashed()
            ->where('reference', 'like', $prefix.'%')
            ->orderByDesc('reference')
            ->lockForUpdate()
            ->value('reference');

        $nextSequence = 1;

        if (is_string($latestReference) && str_starts_with($latestReference, $prefix)) {
            $suffix = substr($latestReference, strlen($prefix));
            if (ctype_digit($suffix)) {
                $nextSequence = (int) $suffix + 1;
            }
        }

        return $prefix.str_pad((string) $nextSequence, 6, '0', STR_PAD_LEFT);
    }
}
