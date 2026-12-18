<?php

namespace App\Services\Analytics;

use App\Models\PublicCaseSummary;
use App\Rules\BribeAmount;
use App\Services\AdminPublicationService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class BribeCalculatorService
{
    private const MINIMUM_GROUP_SIZE = 5;

    public function summarize(array $filters): array
    {
        $cohorts = [];
        $population = 0;
        $selected = 0;
        $sum = BigDecimal::zero();

        // One minimal, streamed query. The unfiltered population is necessary to
        // test fixed cohort membership and small complements across all filters.
        foreach ($this->authorizedAmounts()->cursor() as $row) {
            $amount = $this->validAmount($row->aggregate_bribe_amount, $row->category);
            $current = $this->validAmount($row->current_bribe_amount, $row->category);
            if ($amount === null || $current === null || ! $amount->isEqualTo($current)) {
                continue;
            }

            $date = $row->incident_date === null ? null : substr($row->incident_date, 0, 10);
            // Cohort boundaries never depend on the caller's date range. Null
            // dates/districts are their own cohorts, never inferred as known data.
            $key = json_encode([
                $row->category, $row->division, $row->district,
                $date === null ? null : substr($date, 0, 7),
            ], JSON_THROW_ON_ERROR);
            $cohorts[$key] ??= ['population' => 0, 'selected' => 0];
            $cohorts[$key]['population']++;
            $population++;

            if ($this->matches($row, $date, $filters)) {
                $cohorts[$key]['selected']++;
                $selected++;
                $sum = $sum->plus($amount);
            }
        }

        $complement = $population - $selected;
        $withheld = $selected < self::MINIMUM_GROUP_SIZE
            || ($complement > 0 && $complement < self::MINIMUM_GROUP_SIZE);
        foreach ($cohorts as $cohort) {
            if ($cohort['selected'] > 0
                && ($cohort['selected'] !== $cohort['population'] || $cohort['population'] < self::MINIMUM_GROUP_SIZE)) {
                $withheld = true;
                break;
            }
        }

        return [
            'currency' => 'BDT',
            'average_amount_bdt' => $withheld ? null : (string) $sum->dividedBy($selected, 2, RoundingMode::HALF_UP),
            'eligible_sample_count' => $withheld ? null : $selected,
            'insufficient_data' => $withheld,
            'privacy' => [
                'minimum_group_size' => self::MINIMUM_GROUP_SIZE,
                'policy' => 'whole_atomic_cohorts_and_small_filter_complement',
            ],
        ];
    }

    private function authorizedAmounts(): Builder
    {
        // Keep the existing publication scope inside its own subquery so its
        // approval/visibility columns cannot become ambiguous after the joins.
        $public = PublicCaseSummary::query()->publiclyVisible()
            ->select(['reference', 'category', 'division', 'district', 'incident_date']);
        $query = DB::query()->fromSub($public, 'summaries')
            ->join('reports', 'reports.reference', '=', 'summaries.reference')
            ->join('publication_reviews as reviews', 'reviews.report_id', '=', 'reports.id')
            ->whereNull('reports.deleted_at')
            ->whereIn('reports.status', AdminPublicationService::ELIGIBLE_STATUSES)
            ->whereIn('summaries.category', BribeAmount::CATEGORIES)
            ->whereColumn('summaries.category', 'reports.category')
            ->whereColumn('summaries.category', 'reviews.category')
            ->where('reviews.publication_requested', true)
            ->where('reviews.privacy_cleared', true)
            ->where('reviews.approval_status', 'approved')
            ->whereNull('reviews.revoked_at')
            ->whereNotNull('reviews.aggregate_bribe_amount')
            ->whereNotNull('reviews.authorization_basis')
            ->where('reviews.authorization_basis', '!=', '')
            ->whereNotNull('reviews.monetary_authorization_basis')
            ->where('reviews.monetary_authorization_basis', '!=', '');

        foreach (['authorized', 'privacy_cleared', 'reviewed', 'monetary_authorized'] as $gate) {
            $query->whereNotNull('reviews.'.$gate.'_by')
                ->whereNotNull('reviews.'.$gate.'_at')
                ->where('reviews.'.$gate.'_at', '<=', now());
        }

        return $query->select([
            'summaries.category', 'summaries.division', 'summaries.district', 'summaries.incident_date',
            'reviews.aggregate_bribe_amount', 'reports.bribe_amount as current_bribe_amount',
        ]);
    }

    private function validAmount(mixed $raw, string $category): ?BigDecimal
    {
        if ($raw === null) {
            return null;
        }
        // PDO SQLite represents NUMERIC columns as floats; stringify the stored
        // decimal without arithmetic. Production DECIMAL drivers return strings.
        $value = is_float($raw) ? (string) $raw : $raw;
        $valid = true;
        (new BribeAmount($category))->validate('bribe_amount', $value, function () use (&$valid): void {
            $valid = false;
        });

        return $valid ? BigDecimal::of($value)->toScale(2) : null;
    }

    private function matches(object $row, ?string $date, array $filters): bool
    {
        foreach (['category', 'division', 'district'] as $field) {
            if (isset($filters[$field]) && $row->{$field} !== $filters[$field]) {
                return false;
            }
        }
        if (isset($filters['start_date']) && ($date === null || $date < $filters['start_date'])) {
            return false;
        }

        return ! isset($filters['end_date']) || ($date !== null && $date <= $filters['end_date']);
    }
}
