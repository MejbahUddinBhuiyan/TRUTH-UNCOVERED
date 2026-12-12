<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Enums\ModerationVisibility;
use App\Http\Controllers\Controller;
use App\Models\ModerationCase;
use App\Models\Report;
use App\Models\ReportFlag;
use App\Models\User;
use App\Models\UserModerationAction;
use Illuminate\View\View;

class ModerationDashboardController extends Controller
{
    public function index(): View
    {
        $windowCutoff = now()->subDays((int) config('moderation.repeat_offender_window_days', 90));
        $offenderThreshold = (int) config('moderation.repeat_offender_threshold', 3);

        $stats = [
            'total_flags' => ReportFlag::query()->count(),
            'pending_review' => ModerationCase::query()
                ->where('status', ModerationStatus::PendingReview->value)->count(),
            'high_priority' => ModerationCase::query()
                ->unresolved()
                ->whereIn('priority', [ModerationPriority::High->value, ModerationPriority::Urgent->value])
                ->count(),
            'under_review' => ModerationCase::query()
                ->where('status', ModerationStatus::UnderReview->value)->count(),
            'hidden_reports' => Report::query()
                ->where('moderation_visibility', ModerationVisibility::Hidden->value)->count(),
            'dismissed_cases' => ModerationCase::query()
                ->where('status', ModerationStatus::Dismissed->value)->count(),
            'repeat_offenders' => User::query()
                ->where('is_admin', false)
                ->whereHas('confirmedModerationViolations', fn ($q) => $q->where('created_at', '>=', $windowCutoff), '>=', $offenderThreshold)
                ->count(),
            'active_restrictions' => UserModerationAction::query()->activeRestrictions()->count(),
        ];

        $recentCases = ModerationCase::query()
            ->with(['report:id,uuid,reference,title,category,moderation_visibility', 'assignedAdmin:id,name', 'flags:id,moderation_case_id,reason'])
            ->unresolved()
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 ELSE 3 END")
            ->orderByDesc('eligible_flag_count')
            ->orderBy('queued_at')
            ->limit(8)
            ->get();

        return view('admin.moderation.dashboard', [
            'stats' => $stats,
            'recentCases' => $recentCases,
            'windowDays' => (int) config('moderation.repeat_offender_window_days', 90),
            'queueThreshold' => (int) config('moderation.queue_threshold', 3),
        ]);
    }
}
