<?php

namespace App\Services\Trust;

use App\Models\Institution;
use App\Models\InstitutionTrustScore;
use App\Support\Bangladesh;

/**
 * Aggregate figures for the public dashboard.
 * Only active institutions; only published scores in averages.
 */
class TrustDashboard
{
    public function summary(): array
    {
        $activeIds = Institution::query()->active()->pluck('id');

        $scores = InstitutionTrustScore::query()
            ->whereIn('institution_id', $activeIds)
            ->with('institution:id,uuid,name,division,district,category')
            ->get();

        $scored = $scores->filter->isScored();

        $byDivision = [];
        foreach (Bangladesh::divisions() as $division) {
            $inDivision = $scored->filter(fn ($s) => $s->institution->division === $division);
            $byDivision[] = [
                'division' => $division,
                'average' => $inDivision->isEmpty() ? null : round($inDivision->avg('score'), 1),
                'institutions' => $inDivision->count(),
            ];
        }

        $statusCounts = [
            'scored' => $scored->count(),
            'insufficient_data' => $scores->where('status.value', 'insufficient_data')->count(),
        ];
        $statusCounts['no_data'] = $activeIds->count() - $statusCounts['scored'] - $statusCounts['insufficient_data'];

        return [
            'institutions' => $activeIds->count(),
            'scored' => $scored->count(),
            'eligible_cases' => (int) $scores->sum('eligible_case_count'),
            'average' => $scored->isEmpty() ? null : round($scored->avg('score'), 1),
            'by_division' => $byDivision,
            'outcomes' => [
                'resolved' => (int) $scores->sum('resolved_count'),
                'partially_resolved' => (int) $scores->sum('partially_resolved_count'),
                'unresolved' => (int) $scores->sum('unresolved_count'),
            ],
            'status' => $statusCounts,
            'top' => $scored->sortByDesc('score')->take(5)->values(),
        ];
    }
}
