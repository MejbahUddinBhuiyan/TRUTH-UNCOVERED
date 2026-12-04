<?php

namespace App\Services\Trust;

use App\Models\Institution;
use Illuminate\Support\Collection;

/**
 * Ranks institutions ONLY when they are comparable:
 *  - the score is published (enough eligible verified cases), and
 *  - it was calculated with the current policy version.
 * Everything else is listed separately with the reason it was left out.
 */
class TrustComparison
{
    public const MAX_FILTERED = 20;

    /**
     * @param  array{institutions?: list<string>, category?: ?string, division?: ?string, district?: ?string}  $input
     */
    public function compare(array $input): array
    {
        $institutions = $this->candidates($input);
        $version = config('trust.version');

        $ranked = [];
        $excluded = [];

        foreach ($institutions as $institution) {
            $score = $institution->trustScore;
            $row = [
                'uuid' => $institution->uuid,
                'name' => $institution->name,
                'category' => $institution->category->value,
                'division' => $institution->division,
                'district' => $institution->district,
                'trust' => PublicTrustView::make($score),
            ];

            $reason = match (true) {
                $score === null || $score->status->value === 'no_data' => 'no_data',
                ! $score->isScored() => 'insufficient_data',
                $score->calculation_version !== $version => 'different_policy_version',
                default => null,
            };

            if ($reason === null) {
                $ranked[] = $row;
            } else {
                $excluded[] = $row + ['excluded_reason' => $reason];
            }
        }

        usort($ranked, fn (array $a, array $b) => [$b['trust']['score'], $b['trust']['eligible_case_count'], $a['name']]
            <=> [$a['trust']['score'], $a['trust']['eligible_case_count'], $b['name']]);

        foreach ($ranked as $i => &$row) {
            $row['rank'] = $i + 1;
        }
        unset($row);

        return [
            'calculation_version' => $version,
            'minimum_eligible_cases' => (int) config('trust.minimum_eligible_cases'),
            'ranked' => $ranked,
            'excluded' => $excluded,
        ];
    }

    /**
     * @return Collection<int, Institution>
     */
    private function candidates(array $input): Collection
    {
        $query = Institution::query()->active()->with('trustScore');

        if (! empty($input['institutions'])) {
            return $query->whereIn('uuid', $input['institutions'])->get();
        }

        return $query
            ->filter($input)
            ->orderBy('name')
            ->limit(self::MAX_FILTERED)
            ->get();
    }
}
