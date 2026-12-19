<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EvidenceKind;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\EvidenceItem;
use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EvidenceReviewController extends Controller
{
    public function index(Request $request): View
    {
        $statuses = array_values(array_filter(
            ReportStatus::cases(),
            fn (ReportStatus $status): bool => $status !== ReportStatus::Draft,
        ));

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(array_column($statuses, 'value'))],
            'kind' => ['nullable', Rule::in(EvidenceKind::values())],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            'search.*' => __('admin.evidence.invalid_search'),
            'status.*' => __('admin.evidence.invalid_status'),
            'kind.*' => __('admin.evidence.invalid_kind'),
            'page.*' => __('admin.evidence.invalid_page'),
        ]);

        $reports = Report::query()
            ->select(['id', 'uuid', 'reference', 'title', 'status'])
            ->where('status', '!=', ReportStatus::Draft->value)
            ->whereHas('evidenceItems', function (Builder $query) use ($filters): void {
                if (! empty($filters['kind'])) {
                    $query->where('kind', $filters['kind']);
                }
            })
            ->when(! empty($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(trim($filters['search'] ?? '') !== '', function (Builder $query) use ($filters): void {
                $pattern = '%'.trim($filters['search']).'%';
                $query->where(fn (Builder $search) => $search
                    ->where('reference', 'like', $pattern)
                    ->orWhere('title', 'like', $pattern));
            })
            ->withCount('evidenceItems')
            ->withMax('evidenceItems as latest_evidence_at', 'created_at')
            ->with('evidenceItems:id,report_id,kind')
            ->orderByDesc('latest_evidence_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.evidence.index', [
            'reports' => $reports,
            'statuses' => $statuses,
            'kinds' => EvidenceKind::cases(),
            'filters' => $filters,
        ]);
    }

    public function show(Report $report): View
    {
        abort_if($report->isDraft(), 404);
        Gate::authorize('viewAny', [EvidenceItem::class, $report]);

        // Encryption and file access remain exclusively in the existing vault.
        $items = $report->evidenceItems()
            ->select(['uuid', 'report_id', 'original_name', 'description', 'kind', 'mime_type', 'size_bytes', 'sha256', 'created_at'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(15);

        return view('admin.evidence.show', compact('report', 'items'));
    }
}
