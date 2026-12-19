<?php

namespace App\Services\Analytics;

use App\Enums\ReportCategory;
use App\Models\PublicCaseSummary;
use App\Support\Bangladesh;
use Illuminate\Database\Eloquent\Builder;

class IncidentAnalyticsService
{
    private const MINIMUM_GROUP_SIZE = 5;

    public function summarize(array $filters): array
    {
        $public = PublicCaseSummary::query()->publiclyVisible();
        $query = clone $public;

        foreach (['division', 'district', 'category'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        // Reuse the public directory's inclusive date semantics across drivers.
        if (isset($filters['start_date'])) {
            $query->whereDate('incident_date', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date'])) {
            $query->whereDate('incident_date', '<=', $filters['end_date']);
        }

        $total = (clone $query)->count();
        $hasFilters = collect($filters)->contains(fn ($value) => $value !== null);
        $complement = $hasFilters ? (clone $public)->count() - $total : 0;
        $withheld = $total < self::MINIMUM_GROUP_SIZE
            || ($complement > 0 && $complement < self::MINIMUM_GROUP_SIZE);

        return [
            'total' => $withheld ? null : $total,
            'by_category' => $withheld ? null : $this->breakdown($query, ['category']),
            'by_division' => $withheld ? null : $this->breakdown($query, ['division']),
            'by_district' => $withheld ? null : $this->breakdown($query, ['division', 'district']),
            'by_month' => $withheld ? null : $this->breakdown($query, ['month']),
            'privacy' => [
                'minimum_group_size' => self::MINIMUM_GROUP_SIZE,
                'suppression' => 'whole_partition_and_small_filter_complement',
                'withheld_value' => null,
            ],
        ];
    }

    /**
     * Withhold the entire partition if any bucket is small, including unknowns.
     * Keeping a large bucket beside a hidden small bucket would reveal the latter
     * by subtracting from the headline total. No suppressed bucket count is sent.
     */
    private function breakdown(Builder $query, array $fields): ?array
    {
        $grouped = clone $query;

        if ($fields === ['month']) {
            $month = match ($query->getConnection()->getDriverName()) {
                'sqlite' => "strftime('%Y-%m', incident_date)",
                'pgsql' => "to_char(incident_date, 'YYYY-MM')",
                'sqlsrv' => 'CONVERT(char(7), incident_date, 126)',
                default => "DATE_FORMAT(incident_date, '%Y-%m')",
            };
            $grouped->selectRaw($month.' as month, COUNT(*) as incident_count')
                ->groupByRaw($month)->orderBy('month');
        } else {
            $grouped->select($fields)->selectRaw('COUNT(*) as incident_count')
                ->groupBy($fields);
            foreach ($fields as $field) {
                $grouped->orderBy($field);
            }
        }

        // Query builder returns aggregate rows only, never hydrated case records.
        $rows = $grouped->toBase()->get();
        if ($rows->contains(fn ($row) => (int) $row->incident_count < self::MINIMUM_GROUP_SIZE)) {
            return null;
        }

        return $rows->filter(function ($row) use ($fields) {
            return match ($fields) {
                ['category'] => in_array($row->category, ReportCategory::values(), true),
                ['division'] => in_array($row->division, Bangladesh::divisions(), true),
                ['division', 'district'] => is_string($row->district)
                    && Bangladesh::districtBelongsTo($row->district, $row->division),
                default => $row->month !== null,
            };
        })->map(function ($row) use ($fields) {
            $result = [];
            foreach ($fields as $field) {
                $result[$field] = $row->{$field};
            }
            $result['count'] = (int) $row->incident_count;

            return $result;
        })->values()->all();
    }
}
