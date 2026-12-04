<?php

namespace App\Http\Controllers\Web\Trust;

use App\Enums\InstitutionCategory;
use App\Enums\OutcomeClassification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trust\InstitutionFilterRequest;
use App\Http\Requests\Trust\TrustCompareRequest;
use App\Models\Institution;
use App\Services\Trust\CaseOutcomeInput;
use App\Services\Trust\PublicTrustView;
use App\Services\Trust\TrustComparison;
use App\Services\Trust\TrustDashboard;
use App\Services\Trust\TrustScoreCalculator;
use App\Support\Bangladesh;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public Trust Score pages. Read-only; all values come from the database.
 */
class TrustPageController extends Controller
{
    public function dashboard(TrustDashboard $dashboard): View
    {
        return view('trust.dashboard', ['summary' => $dashboard->summary()]);
    }

    public function index(InstitutionFilterRequest $request): View
    {
        $institutions = Institution::query()
            ->active()
            ->filter($request->filters())
            ->with('trustScore')
            ->orderBy('name')
            ->paginate($request->perPage())
            ->withQueryString();

        return view('trust.institutions.index', [
            'institutions' => $institutions,
            'filters' => $request->filters(),
            'options' => $this->filterOptions(),
        ]);
    }

    public function show(Institution $institution): View
    {
        abort_unless($institution->is_active, 404);

        return view('trust.institutions.show', [
            'institution' => $institution,
            'trust' => PublicTrustView::make($institution->trustScore),
        ]);
    }

    public function methodology(TrustScoreCalculator $calculator): View
    {
        // Live worked example, calculated by the real engine.
        $example = $calculator->calculate([
            new CaseOutcomeInput('ex-1', OutcomeClassification::Resolved, 5),
            new CaseOutcomeInput('ex-2', OutcomeClassification::Resolved, 30),
            new CaseOutcomeInput('ex-3', OutcomeClassification::Resolved),
            new CaseOutcomeInput('ex-4', OutcomeClassification::Resolved),
            new CaseOutcomeInput('ex-5', OutcomeClassification::PartiallyResolved),
            new CaseOutcomeInput('ex-6', OutcomeClassification::Unresolved),
        ]);

        return view('trust.methodology', [
            'policy' => config('trust'),
            'example' => $example,
            'calculator' => $calculator,
        ]);
    }

    public function compare(Request $request, TrustComparison $comparison): View
    {
        $result = null;

        // Only validate once the visitor has actually submitted something.
        if ($request->hasAny(['institutions', 'category', 'division', 'district'])) {
            $validated = app(TrustCompareRequest::class)->validated();
            $result = $comparison->compare($validated);
        }

        return view('trust.compare', [
            'result' => $result,
            'selected' => (array) $request->input('institutions', []),
            'filters' => $request->only(['category', 'division', 'district']),
            'options' => $this->filterOptions(),
            'choices' => Institution::query()->active()->orderBy('name')->get(['uuid', 'name', 'district']),
        ]);
    }

    private function filterOptions(): array
    {
        return [
            'categories' => InstitutionCategory::values(),
            'divisions' => Bangladesh::divisions(),
            'districts' => config('bangladesh.divisions'),
        ];
    }
}
