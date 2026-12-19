<?php

namespace App\Services\DuplicateDetection;

use App\Enums\ReportStatus;
use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Picks a bounded, indexed set of older reports worth comparing.
 * Never sends "every report" to the AI service.
 */
class CandidateReportService
{
    /**
     * @return Collection<int, Report>
     */
    public function candidatesFor(Report $report): Collection
    {
        $cfg = config('duplicate_detection.candidates');

        $query = Report::query()
            // Soft-deleted reports are excluded by the model's SoftDeletes scope.
            ->whereKeyNot($report->id)
            ->where('status', '!=', ReportStatus::Draft->value)
            ->whereNotNull('submitted_at')
            ->select([
                'id', 'title', 'description', 'category', 'incident_date', 'incident_time',
                'latitude', 'longitude', 'division', 'district', 'upazila_or_location',
            ]);

        // Date window (reports with no date are kept: we do not guess).
        if ($report->incident_date !== null) {
            $from = $report->incident_date->copy()->subDays($cfg['window_days'])->toDateString();
            $to = $report->incident_date->copy()->addDays($cfg['window_days'])->toDateString();
            $query->where(function (Builder $q) use ($from, $to): void {
                $q->whereNull('incident_date')->orWhereBetween('incident_date', [$from, $to]);
            });
        }

        // Region: same division, unknown division, or inside a coordinate box.
        if ($report->division !== null) {
            $query->where(function (Builder $q) use ($report, $cfg): void {
                $q->whereNull('division')->orWhere('division', $report->division);

                if ($report->latitude !== null && $report->longitude !== null) {
                    $d = $cfg['bbox_degrees'];
                    $q->orWhere(function (Builder $box) use ($report, $d): void {
                        $box->whereBetween('latitude', [$report->latitude - $d, $report->latitude + $d])
                            ->whereBetween('longitude', [$report->longitude - $d, $report->longitude + $d]);
                    });
                }
            });
        }

        // Category is NOT a filter (citizens pick inconsistent categories);
        // it only decides ordering so same-category reports are compared first.
        if ($report->category !== null) {
            $query->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [$report->category->value]);
        }

        return $query->orderByDesc('submitted_at')->orderByDesc('id')->limit($cfg['limit'])->get();
    }
}
