<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PublicationReviewRequest;
use App\Models\AdminAuditEvent;
use App\Models\PublicationReview;
use App\Models\Report;
use App\Services\AdminPublicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicationReviewController extends Controller
{
    public function __construct(private readonly AdminPublicationService $publication) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'state' => ['nullable', Rule::in(AdminPublicationService::STATES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            'search.*' => __('admin.publication.validation.invalid_field'),
            'state.*' => __('admin.publication.validation.invalid_field'),
            'page.*' => __('admin.publication.validation.invalid_field'),
        ]);

        $query = $this->publication->queue()->with(['publicationReview', 'publicSummary']);
        if (($term = trim($filters['search'] ?? '')) !== '') {
            $query->where(fn ($reports) => $reports->where('reference', 'like', '%'.$term.'%')
                ->orWhere('title', 'like', '%'.$term.'%'));
        }
        if (! empty($filters['state'])) {
            $this->publication->filterState($query, $filters['state']);
        }

        $reports = $query->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(function (Report $report): Report {
                $report->setAttribute('publication_state', $this->publication->state($report));

                return $report;
            });

        return view('admin.publication.index', [
            'reports' => $reports, 'filters' => $filters, 'states' => AdminPublicationService::STATES,
        ]);
    }

    public function show(Report $report): View
    {
        abort_if($report->isDraft(), 404);
        $report->load(['publicationReview', 'publicSummary']);
        $review = $report->publicationReview ?? new PublicationReview;
        $events = AdminAuditEvent::query()->where('report_id', $report->id)
            ->where('action', 'like', 'publication.%')->with('actor')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15, ['*'], 'history_page')->withQueryString();

        return view('admin.publication.show', [
            'report' => $report, 'review' => $review, 'events' => $events,
            'state' => $this->publication->state($report), 'eligible' => $this->publication->eligible($report),
            'categories' => ReportCategory::cases(),
            'suggestedDraft' => $this->publication->suggestedDraft($report),
        ]);
    }

    public function update(PublicationReviewRequest $request, Report $report): RedirectResponse
    {
        $validated = $request->validated();
        $this->publication->handle($report, $request->user(), $validated['action'], $validated, (int) $validated['version']);

        return redirect()->route('admin.publication.show', $report)
            ->with('success', __('admin.publication.saved'))
            ->with('saved_action', $validated['action']);
    }
}
