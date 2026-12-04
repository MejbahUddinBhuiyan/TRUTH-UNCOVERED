<?php

namespace App\Http\Controllers\Web\Trust;

use App\Enums\InstitutionCategory;
use App\Enums\OutcomeClassification;
use App\Enums\VerificationState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trust\InstitutionRequest;
use App\Http\Requests\Trust\OutcomeFixtureRequest;
use App\Models\Institution;
use App\Models\VerifiedCaseOutcome;
use App\Services\Trust\OutcomeFixtureService;
use App\Services\Trust\TrustScoreRecalculator;
use App\Support\Bangladesh;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin pages. Routes are protected by `auth` + `can:manage-trust`.
 */
class TrustAdminPageController extends Controller
{
    public function index(): View
    {
        return view('trust.admin.index', [
            'institutions' => Institution::query()
                ->with('trustScore')
                ->withCount('caseOutcomes')
                ->orderBy('name')
                ->paginate(20),
            'options' => $this->options(),
        ]);
    }

    public function store(InstitutionRequest $request): RedirectResponse
    {
        $institution = Institution::create($request->validated() + ['is_active' => $request->boolean('is_active')]);

        return redirect()
            ->route('trust.admin.show', $institution)
            ->with('status', __('trust.admin.saved'));
    }

    public function show(Institution $institution): View
    {
        $institution->load(['trustScore']);

        return view('trust.admin.show', [
            'institution' => $institution,
            'outcomes' => $institution->caseOutcomes()->orderByDesc('effective_date')->orderByDesc('id')->get(),
            'contributions' => $institution->trustContributions()->orderBy('case_uuid')->get(),
            'logs' => $institution->trustAuditLogs()->with('user')->latest('id')->limit(15)->get(),
            'options' => $this->options(),
            'editing' => null,
        ]);
    }

    public function update(InstitutionRequest $request, Institution $institution): RedirectResponse
    {
        $institution->update($request->validated() + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('trust.admin.saved'));
    }

    public function recalculate(Request $request, Institution $institution, TrustScoreRecalculator $recalculator): RedirectResponse
    {
        Gate::authorize('recalculate', $institution);

        $recalculator->recalculate($institution, 'manual_web', $request->user()->id);

        return back()->with('status', __('trust.admin.recalculated'));
    }

    public function recalculateAll(Request $request, TrustScoreRecalculator $recalculator): RedirectResponse
    {
        $count = 0;

        Institution::query()->orderBy('id')->each(function (Institution $institution) use ($recalculator, $request, &$count) {
            $recalculator->recalculate($institution, 'manual_web_all', $request->user()->id);
            $count++;
        });

        return back()->with('status', __('trust.admin.recalculated_all', ['count' => $count]));
    }

    public function storeOutcome(OutcomeFixtureRequest $request, OutcomeFixtureService $fixtures): RedirectResponse
    {
        $outcome = $fixtures->create($request->validated(), $request->user()->id);

        return redirect()
            ->route('trust.admin.show', $outcome->institution)
            ->with('status', __('trust.admin.saved'));
    }

    public function editOutcome(VerifiedCaseOutcome $outcome): View
    {
        $institution = $outcome->institution->load('trustScore');

        return view('trust.admin.show', [
            'institution' => $institution,
            'outcomes' => $institution->caseOutcomes()->orderByDesc('effective_date')->orderByDesc('id')->get(),
            'contributions' => $institution->trustContributions()->orderBy('case_uuid')->get(),
            'logs' => $institution->trustAuditLogs()->with('user')->latest('id')->limit(15)->get(),
            'options' => $this->options(),
            'editing' => $outcome,
        ]);
    }

    public function updateOutcome(
        OutcomeFixtureRequest $request,
        VerifiedCaseOutcome $outcome,
        OutcomeFixtureService $fixtures,
    ): RedirectResponse {
        $fixtures->update($outcome, $request->validated(), $request->user()->id);

        return redirect()
            ->route('trust.admin.show', $outcome->fresh()->institution)
            ->with('status', __('trust.admin.saved'));
    }

    public function destroyOutcome(VerifiedCaseOutcome $outcome): RedirectResponse
    {
        $institution = $outcome->institution;
        $outcome->delete();

        return redirect()
            ->route('trust.admin.show', $institution)
            ->with('status', __('trust.admin.deleted'));
    }

    private function options(): array
    {
        return [
            'categories' => InstitutionCategory::values(),
            'divisions' => Bangladesh::divisions(),
            'districts' => config('bangladesh.divisions'),
            'states' => VerificationState::values(),
            'outcomes' => OutcomeClassification::values(),
        ];
    }
}
