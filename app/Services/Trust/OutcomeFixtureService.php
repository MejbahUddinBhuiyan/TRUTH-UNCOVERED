<?php

namespace App\Services\Trust;

use App\Models\Institution;
use App\Models\VerifiedCaseOutcome;
use Illuminate\Support\Str;

/**
 * Shared by the admin API and the admin web pages.
 * Saving triggers recalculation through the model observer.
 */
class OutcomeFixtureService
{
    public function create(array $validated, int $userId): VerifiedCaseOutcome
    {
        $data = $this->map($validated);
        $data['case_uuid'] ??= (string) Str::uuid();
        $data['reviewed_by'] = $userId;
        $data['is_synthetic'] = true;

        return VerifiedCaseOutcome::create($data);
    }

    public function update(VerifiedCaseOutcome $outcome, array $validated, int $userId): VerifiedCaseOutcome
    {
        $data = $this->map($validated);
        $data['reviewed_by'] = $userId;

        $outcome->update($data);

        return $outcome;
    }

    private function map(array $data): array
    {
        if (array_key_exists('case_uuid', $data) && empty($data['case_uuid'])) {
            unset($data['case_uuid']);
        }

        if (isset($data['institution_uuid'])) {
            $data['institution_id'] = Institution::where('uuid', $data['institution_uuid'])->value('id');
            unset($data['institution_uuid']);
        }

        return $data;
    }
}
