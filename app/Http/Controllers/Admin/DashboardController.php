<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\AdminAuditLogQuery;
use App\Services\AdminPublicationService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the administrator dashboard.
     */
    public function index(AdminPublicationService $publication, AdminAuditLogQuery $audit): View
    {
        // Count reports by their existing lifecycle status.
        $counts = Report::query()
            ->where('status', '!=', ReportStatus::Draft->value)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = [
            'total_reports' => (int) $counts->sum(),

            'pending' => (int) (
                $counts[ReportStatus::Submitted->value] ?? 0
            ),

            'under_review' => (int) (
                $counts[ReportStatus::UnderReview->value] ?? 0
            ),

            'needs_info' => (int) (
                $counts[ReportStatus::NeedsInfo->value] ?? 0
            ),

            'verified' => (int) (
                $counts[ReportStatus::Verified->value] ?? 0
            ),

            'action_taken' => (int) (
                $counts[ReportStatus::ActionTaken->value] ?? 0
            ),

            'closed' => (int) (
                $counts[ReportStatus::Closed->value] ?? 0
            ),

            'rejected' => (int) (
                $counts[ReportStatus::Rejected->value] ?? 0
            ),
            'evidence_reports' => Report::query()
                ->where('status', '!=', ReportStatus::Draft->value)
                ->whereHas('evidenceItems')->count(),
            'publication_pending' => $publication->filterState($publication->queue(), 'awaiting')->count(),
        ];

        // Show the eight most recently submitted reports.
        $recentReports = Report::query()
            ->where('status', '!=', ReportStatus::Draft->value)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get([
                'id',
                'uuid',
                'reference',
                'title',
                'category',
                'status',
                'division',
                'district',
                'submitted_at',
            ]);

        return view('admin.dashboard', [
            'stats' => $stats,
            'recentReports' => $recentReports,
            'recentUpdatedReports' => Report::query()
                ->where('status', '!=', ReportStatus::Draft->value)
                ->orderByDesc('updated_at')->orderByDesc('id')->limit(6)
                ->get(['id', 'uuid', 'reference', 'title', 'status', 'updated_at']),
            'recentDecisions' => $audit->filtered([])
                ->whereIn('source', ['status', 'admin'])->whereNotNull('report_uuid')->limit(6)->get()
                ->map(fn ($event) => $audit->normalize($event)),
        ]);
    }
}
