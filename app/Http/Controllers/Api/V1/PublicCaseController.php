<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PublicCaseSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicCaseController extends Controller
{
    /**
     * GET /api/v1/public/reports
     * List, search, filter, and paginate public reports.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'category' => ['sometimes', 'string', 'max:60'],
            'division' => ['sometimes', 'string', 'max:80'],
            'district' => ['sometimes', 'string', 'max:100'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,30'],
        ]);

        if (
            isset($filters['from'], $filters['to'])
            && $filters['from'] > $filters['to']
        ) {
            throw ValidationException::withMessages([
                'to' => [
                    'The end date must not be earlier than the start date.',
                ],
            ]);
        }

        $query = PublicCaseSummary::query()
            ->publiclyVisible();

        // Search public text fields.
        if (! empty($filters['search'])) {
            $term = trim($filters['search']);

            if ($term !== '') {
                $pattern = '%'.$term.'%';

                $query->where(
                    function (Builder $builder) use ($pattern) {
                        $builder
                            ->where('title', 'like', $pattern)
                            ->orWhere('summary', 'like', $pattern)
                            ->orWhere('reference', 'like', $pattern)
                            ->orWhere(
                                'institution_name',
                                'like',
                                $pattern
                            );
                    }
                );
            }
        }

        // Optional exact-match filters.
        foreach (['category', 'division', 'district'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        // Filter by incident date.
        if (! empty($filters['from'])) {
            $query->whereDate(
                'incident_date',
                '>=',
                $filters['from']
            );
        }

        if (! empty($filters['to'])) {
            $query->whereDate(
                'incident_date',
                '<=',
                $filters['to']
            );
        }

        $reports = $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 10));

        return response()->json([
            'data' => $reports->getCollection()
                ->map(
                    fn (PublicCaseSummary $report) => $this->formatPublicReport($report)
                )
                ->values(),

            'meta' => [
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'per_page' => $reports->perPage(),
                'total' => $reports->total(),
            ],
        ]);
    }

    /**
     * GET /api/v1/public/reports/{reference}
     * Show an individual published report.
     */
    public function show(string $reference): JsonResponse
    {
        $report = PublicCaseSummary::query()
            ->publiclyVisible()
            ->where('reference', $reference)
            ->firstOrFail();

        return response()->json([
            'data' => $this->formatPublicReport($report),
            'notice' => 'Publication approval does not '
                .'independently establish an allegation as fact.',
        ]);
    }

    /**
     * GET /api/v1/public/report-filters
     * Return public categories and divisions.
     */
    public function filters(): JsonResponse
    {
        $publicQuery = PublicCaseSummary::query()
            ->publiclyVisible();

        $categories = (clone $publicQuery)
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $divisions = (clone $publicQuery)
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

        return response()->json([
            'categories' => $categories,
            'divisions' => $divisions,
        ]);
    }

    /**
     * Return approved public fields only.
     */
    private function formatPublicReport(
        PublicCaseSummary $report
    ): array {
        return [
            'reference' => $report->reference,
            'title' => $report->title,
            'summary' => $report->summary,
            'category' => $report->category,
            'division' => $report->division,
            'district' => $report->district,
            'institution_name' => $report->institution_name,
            'incident_date' => $report->incident_date
                ?->toDateString(),
            'published_at' => $report->published_at
                ?->toIso8601String(),
        ];
    }
}
