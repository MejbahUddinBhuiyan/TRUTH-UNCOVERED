<?php

namespace App\View\Composers;

use App\Models\Report;
use App\Services\ImpactStories\CaseOutcomeService;
use App\Services\ImpactStories\ImpactStoryService;
use Illuminate\View\View;

/** Documented outcome panel on the existing admin report page (Impact Stories). */
class AdminReportOutcomeComposer
{
    public function __construct(
        private readonly CaseOutcomeService $outcomes,
        private readonly ImpactStoryService $stories,
    ) {}

    public function compose(View $view): void
    {
        $report = $view->getData()['report'] ?? null;
        if (! $report instanceof Report) {
            return;
        }
        $view->with('outcomePanel', [
            'outcome' => $report->caseOutcome()->with(['recorder:id,name', 'verifier:id,name'])->first(),
            'canRecord' => $this->outcomes->canRecord($report),
            'canCreateStory' => $this->stories->isEligible($report),
            'stories' => $report->impactStories()->latest('id')->get(['id', 'uuid', 'title_en', 'title_bn', 'status']),
        ]);
    }
}
