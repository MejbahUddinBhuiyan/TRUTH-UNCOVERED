<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportCategory;
use App\Http\Controllers\Controller;
use App\Models\ImpactStory;
use App\Models\Report;
use App\Models\User;
use App\Services\ImpactStories\ImpactStoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ImpactStoryController extends Controller
{
    public function __construct(private readonly ImpactStoryService $stories) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(ImpactStory::STATUSES)],
            'category' => ['nullable', Rule::in(ReportCategory::values())],
            'author' => ['nullable', 'integer'],
            'published_from' => ['nullable', 'date_format:Y-m-d'],
            'published_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:published_from'],
        ]);

        $query = ImpactStory::query()->with(['author:id,name', 'report:id,uuid,reference,title,deleted_at']);
        if (filled($filters['search'] ?? null)) {
            $pattern = '%'.trim($filters['search']).'%';
            $query->where(fn ($q) => $q->where('title_en', 'like', $pattern)->orWhere('title_bn', 'like', $pattern));
        }
        foreach (['status' => 'status', 'category' => 'category', 'author' => 'author_id'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->where($column, $filters[$key]);
            }
        }
        if (filled($filters['published_from'] ?? null)) {
            $query->where('published_at', '>=', Carbon::parse($filters['published_from'])->startOfDay());
        }
        if (filled($filters['published_to'] ?? null)) {
            $query->where('published_at', '<', Carbon::parse($filters['published_to'])->addDay()->startOfDay());
        }

        $counts = ImpactStory::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.impact-stories.index', [
            'stories' => $query->latest('updated_at')->latest('id')->paginate(15)->withQueryString(),
            'filters' => $filters,
            'counts' => $counts,
            'authors' => User::query()->whereIn('id', ImpactStory::query()->select('author_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        $eligible = $this->stories->eligibleReportsQuery()->with('caseOutcome')->orderByDesc('updated_at')->limit(200)->get();
        $selected = $request->filled('report') ? $eligible->firstWhere('uuid', $request->query('report')) : null;

        return view('admin.impact-stories.form', [
            'story' => new ImpactStory(['category' => $selected?->category?->value, 'outcome_date' => $selected?->caseOutcome?->outcome_date]),
            'eligible' => $eligible,
            'selected' => $selected,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $report = Report::query()->where('uuid', $data['report'])->firstOrFail();
        $story = $this->stories->create($report, $request->user(), $data);

        return $this->afterSave($request, $story, (int) $story->version);
    }

    public function show(ImpactStory $impactStory): View
    {
        $impactStory->load(['report.user:id,name', 'caseOutcome.recorder:id,name', 'caseOutcome.verifier:id,name', 'author:id,name', 'reviewer:id,name']);

        return view('admin.impact-stories.show', [
            'story' => $impactStory,
            'history' => $this->stories->history($impactStory),
            'privacyIssues' => $this->stories->privacyIssues($impactStory),
            'isAuthor' => $impactStory->requiresAnotherReviewer(request()->user()),
        ]);
    }

    public function edit(ImpactStory $impactStory): View
    {
        abort_unless($impactStory->isEditable(), 404);
        $impactStory->load('report.caseOutcome');

        return view('admin.impact-stories.form', ['story' => $impactStory, 'eligible' => collect(), 'selected' => $impactStory->report]);
    }

    public function update(Request $request, ImpactStory $impactStory): RedirectResponse
    {
        $data = $this->validated($request, false);
        $story = $this->stories->update($impactStory, $request->user(), $data, (int) $data['version']);

        return $this->afterSave($request, $story, (int) $story->version);
    }

    public function submit(Request $request, ImpactStory $impactStory): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $this->stories->submit($impactStory, $request->user(), (int) $data['version']);

        return redirect()->route('admin.impact-stories.show', $impactStory)->with('success', __('impact.admin.submitted'));
    }

    public function review(Request $request, ImpactStory $impactStory): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in([ImpactStory::APPROVED, ImpactStory::CHANGES_REQUESTED, ImpactStory::REJECTED])],
            'comment' => ['nullable', 'string', 'max:2000'],
            'privacy_confirmed' => ['nullable', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $this->stories->review($impactStory, $request->user(), $data['decision'], $data['comment'] ?? null, (int) $data['version'], $request->boolean('privacy_confirmed'));

        return redirect()->route('admin.impact-stories.show', $impactStory)->with('success', __('impact.admin.reviewed.'.$data['decision']));
    }

    public function publish(Request $request, ImpactStory $impactStory): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $this->stories->publish($impactStory, $request->user(), (int) $data['version']);

        return redirect()->route('admin.impact-stories.show', $impactStory)->with('success', __('impact.admin.published'));
    }

    public function withdraw(Request $request, ImpactStory $impactStory): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000'], 'version' => ['required', 'integer', 'min:1']]);
        $this->stories->withdraw($impactStory, $request->user(), $data['reason'], (int) $data['version']);

        return redirect()->route('admin.impact-stories.show', $impactStory)->with('success', __('impact.admin.withdrawn'));
    }

    public function archive(Request $request, ImpactStory $impactStory): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000'], 'version' => ['required', 'integer', 'min:1']]);
        $this->stories->archive($impactStory, $request->user(), $data['reason'], (int) $data['version']);

        return redirect()->route('admin.impact-stories.show', $impactStory)->with('success', __('impact.admin.archived'));
    }

    private function afterSave(Request $request, ImpactStory $story, int $version): RedirectResponse
    {
        $intent = $request->input('intent', 'draft');
        if ($intent === 'submit') {
            try {
                $this->stories->submit($story, $request->user(), $version);
            } catch (ValidationException $exception) {
                // The draft is saved; show what still blocks submission.
                return redirect()->route('admin.impact-stories.edit', $story)
                    ->withErrors($exception->errors())->with('success', __('impact.admin.saved_not_submitted'));
            }

            return redirect()->route('admin.impact-stories.show', $story)->with('success', __('impact.admin.submitted'));
        }
        if ($intent === 'preview') {
            return redirect()->to(route('admin.impact-stories.show', $story).'#preview')->with('success', __('impact.admin.saved'));
        }

        return redirect()->route('admin.impact-stories.edit', $story)->with('success', __('impact.admin.saved'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $long = ['nullable', 'string', 'max:5000'];

        return $request->validate([
            'report' => $creating ? ['required', 'uuid'] : ['prohibited'],
            'version' => $creating ? ['prohibited'] : ['required', 'integer', 'min:1'],
            'intent' => ['nullable', Rule::in(['draft', 'preview', 'submit'])],
            'category' => ['required', Rule::in(ReportCategory::values())],
            'location_en' => ['nullable', 'string', 'max:120'],
            'location_bn' => ['nullable', 'string', 'max:120'],
            'outcome_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'title_en' => ['required', 'string', 'min:5', 'max:160'],
            'title_bn' => ['nullable', 'string', 'max:160'],
            'summary_en' => ['nullable', 'string', 'max:400'],
            'summary_bn' => ['nullable', 'string', 'max:400'],
            'challenge_en' => $long, 'challenge_bn' => $long,
            'action_en' => $long, 'action_bn' => $long,
            'outcome_en' => $long, 'outcome_bn' => $long,
            'impact_en' => $long, 'impact_bn' => $long,
            'privacy_checklist' => ['nullable', 'array'],
            'privacy_checklist.*' => ['boolean'],
        ]);
    }
}
