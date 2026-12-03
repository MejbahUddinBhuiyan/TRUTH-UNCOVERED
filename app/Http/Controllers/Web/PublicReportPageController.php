<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PublicCaseSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PublicReportPageController extends Controller
{
    public function index(Request $request): View
    {

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:60'],
            'division' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        if (
            ! empty($filters['from'])
            && ! empty($filters['to'])
            && $filters['from'] > $filters['to']
        ) {
            throw ValidationException::withMessages([
                'to' => 'End date must not be earlier than start date.',
            ]);
        }

        // Only approved, published reports are accessible.
        $query = PublicCaseSummary::query()
            ->publiclyVisible();

        if (! empty($filters['search'])) {
            $pattern = '%'.trim($filters['search']).'%';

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

        foreach (['category', 'division'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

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

        // Filter options must exclude unpublished records.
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

        $reports = $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(9)
            ->withQueryString();

        return view('public-reports.index', [
            'reports' => $reports,
            'categories' => $categories,
            'divisions' => $divisions,
            'filters' => $filters,
        ]);
    }

    /**
     * Display one approved public report.
     */
    public function show(string $reference): View
    {
        $report = PublicCaseSummary::query()
            ->publiclyVisible()
            ->where('reference', $reference)
            ->firstOrFail();

        return view('public-reports.show', [
            'report' => $report,
        ]);
    }
}
