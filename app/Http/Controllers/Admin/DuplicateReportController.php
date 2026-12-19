<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportCategory;
use App\Exceptions\DuplicateDetection\DuplicateAlreadyReviewed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DuplicateDecisionRequest;
use App\Models\DuplicateDetectionRun;
use App\Models\DuplicateReportMatch;
use App\Services\DuplicateDetection\DuplicateReviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DuplicateReportController extends Controller
{
    private const SORTS = ['similarity_desc', 'similarity_asc', 'newest', 'oldest'];

    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(ReportCategory::values())],
            'status' => ['nullable', Rule::in(DuplicateReportMatch::STATUSES)],
            'min' => ['nullable', 'numeric', 'between:0,100'],
            'max' => ['nullable', 'numeric', 'between:0,100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ]);

        $query = DuplicateReportMatch::query()->with(['reportA', 'reportB']);

        if (! empty($f['status'])) {
            $query->where('review_status', $f['status']);
        }

        if (isset($f['min']) && $f['min'] !== null) {
            $query->where('overall_similarity', '>=', $f['min'] / 100);
        }

        if (isset($f['max']) && $f['max'] !== null) {
            $query->where('overall_similarity', '<=', $f['max'] / 100);
        }

        if (! empty($f['from'])) {
            $query->whereDate('created_at', '>=', $f['from']);
        }

        if (! empty($f['to'])) {
            $query->whereDate('created_at', '<=', $f['to']);
        }

        if (! empty($f['category'])) {
            $cat = $f['category'];
            $query->where(function (Builder $q) use ($cat): void {
                $q->whereHas('reportA', fn (Builder $r) => $r->where('category', $cat))
                    ->orWhereHas('reportB', fn (Builder $r) => $r->where('category', $cat));
            });
        }

        if (! empty($f['q'])) {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';
            $match = fn (Builder $r) => $r->where(function (Builder $w) use ($like): void {
                $w->where('title', 'like', $like)->orWhere('reference', 'like', $like);
            });
            $query->where(function (Builder $q) use ($match): void {
                $q->whereHas('reportA', $match)->orWhereHas('reportB', $match);
            });
        }

        match ($f['sort'] ?? 'similarity_desc') {
            'similarity_asc' => $query->orderBy('overall_similarity')->orderBy('id'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            default => $query->orderByDesc('overall_similarity')->orderByDesc('id'),
        };

        return view('admin.duplicates.index', [
            'matches' => $query->paginate(15)->withQueryString(),
            'stats' => $this->stats(),
            'filters' => $f,
            'categories' => ReportCategory::cases(),
            'sorts' => self::SORTS,
        ]);
    }

    public function show(DuplicateReportMatch $match): View
    {
        $match->load(['reportA', 'reportB', 'events.admin', 'link', 'reviewer']);

        return view('admin.duplicates.show', [
            'match' => $match,
            'evidenceA' => $this->evidenceCount($match->report_a_id),
            'evidenceB' => $this->evidenceCount($match->report_b_id),
        ]);
    }

    public function decide(DuplicateDecisionRequest $request, DuplicateReportMatch $match, DuplicateReviewService $service): RedirectResponse
    {
        try {
            $service->decide($match, $request->user(), $request->validated('decision'), $request->validated('note'));
        } catch (DuplicateAlreadyReviewed) {
            return back()->withErrors(['decision' => __('duplicates.decision.already_reviewed')]);
        }

        $key = match ($request->validated('decision')) {
            DuplicateReviewService::CONFIRM => 'done_confirmed',
            DuplicateReviewService::DISMISS => 'done_dismissed',
            default => 'done_kept',
        };

        return redirect()
            ->route('duplicates.show', $match->id)
            ->with('status', __('duplicates.decision.'.$key));
    }

    public function status(Request $request): View
    {
        $f = $request->validate(['state' => ['nullable', Rule::in(DuplicateDetectionRun::STATUSES)]]);

        $runs = DuplicateDetectionRun::query()
            ->with('report')
            ->when(! empty($f['state']), fn (Builder $q) => $q->where('processing_status', $f['state']))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('admin.duplicates.status', ['runs' => $runs, 'filters' => $f, 'stats' => $this->stats()]);
    }

    public function retry(DuplicateDetectionRun $run, Request $request, DuplicateReviewService $service): RedirectResponse
    {
        $queued = $service->retry($run, $request->user());

        return back()->with('status', $queued ? __('duplicates.status_page.retry_queued') : __('duplicates.status_page.retry_not_needed'));
    }

    /**
     * @return array<string, int>
     */
    private function stats(): array
    {
        $runs = DuplicateDetectionRun::query();

        return [
            'analyzed' => (clone $runs)->where('processing_status', DuplicateDetectionRun::COMPLETED)->distinct()->count('report_id'),
            'pending_analysis' => (clone $runs)->whereIn('processing_status', [DuplicateDetectionRun::PENDING, DuplicateDetectionRun::PROCESSING])->count(),
            'failed' => (clone $runs)->where('processing_status', DuplicateDetectionRun::FAILED)->count(),
            'pairs' => DuplicateReportMatch::count(),
            'pending_review' => DuplicateReportMatch::where('review_status', DuplicateReportMatch::PENDING)->count(),
            'confirmed' => DuplicateReportMatch::where('review_status', DuplicateReportMatch::CONFIRMED)->count(),
            'dismissed' => DuplicateReportMatch::where('review_status', DuplicateReportMatch::DISMISSED)->count(),
        ];
    }

    /**
     * Count only. File access stays behind the evidence module's own permissions.
     */
    private function evidenceCount(int $reportId): ?int
    {
        if (! Schema::hasTable('evidence_items')) {
            return null;
        }

        return DB::table('evidence_items')->where('report_id', $reportId)->count();
    }
}
