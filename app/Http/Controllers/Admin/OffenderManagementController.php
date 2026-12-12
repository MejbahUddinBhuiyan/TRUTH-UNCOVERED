<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserModerationActionType;
use App\Exceptions\ModerationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OffenderActionRequest;
use App\Http\Requests\Admin\RevokeModerationActionRequest;
use App\Models\ModerationCase;
use App\Models\ModerationDecision;
use App\Models\User;
use App\Models\UserModerationAction;
use App\Services\Moderation\RepeatOffenderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OffenderManagementController extends Controller
{
    public function __construct(
        private readonly RepeatOffenderService $offenderService
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', Rule::in(['restricted', 'recommended'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $offenders = $this->offenderService
            ->offendersQuery($filters)
            ->paginate(15)
            ->withQueryString();

        return view('admin.moderation.offenders', [
            'offenders' => $offenders,
            'filters' => $filters,
            'threshold' => (int) config('moderation.repeat_offender_threshold', 3),
            'windowDays' => (int) config('moderation.repeat_offender_window_days', 90),
        ]);
    }

    public function show(User $user): View
    {
        abort_if($user->isAdmin(), 404);

        $confirmedCount = $this->offenderService->confirmedViolationCount($user);
        $recommendation = $this->offenderService->recommendationLevel($confirmedCount);

        $confirmedDecisions = ModerationDecision::query()
            ->with(['report:id,uuid,reference,title', 'moderationCase:id,uuid', 'administrator:id,name'])
            ->where('target_user_id', $user->id)
            ->where('confirms_violation', true)
            ->whereNull('overturned_at')
            ->latest('created_at')
            ->get();

        $actions = $user->moderationActions()
            ->with(['administrator:id,name', 'revokedByAdmin:id,name', 'relatedCase:id,uuid'])
            ->get();

        return view('admin.moderation.offender-details', [
            'offender' => $user,
            'confirmedCount' => $confirmedCount,
            'recommendation' => $recommendation,
            'confirmedDecisions' => $confirmedDecisions,
            'actions' => $actions,
            'warningsCount' => $actions->where('action_type', UserModerationActionType::Warning)->count(),
            'priorRestrictionsCount' => $actions->filter(fn ($a) => $a->action_type->isRestriction())->count(),
            'actionTypes' => UserModerationActionType::cases(),
            'windowDays' => (int) config('moderation.repeat_offender_window_days', 90),
        ]);
    }

    public function storeAction(OffenderActionRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $relatedCase = ! empty($data['related_case_uuid'])
            ? ModerationCase::where('uuid', $data['related_case_uuid'])->first()
            : null;

        try {
            $this->offenderService->issueAction(
                targetUser: $user,
                administrator: $request->user(),
                type: UserModerationActionType::from($data['action']),
                reason: $data['reason'],
                durationDays: isset($data['duration_days']) ? (int) $data['duration_days'] : null,
                relatedCase: $relatedCase
            );
        } catch (ModerationException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.moderation.offenders.show', $user)
            ->with('status', __('moderation.messages.user_action_recorded'));
    }

    public function revokeAction(RevokeModerationActionRequest $request, UserModerationAction $action): RedirectResponse
    {
        try {
            $revoked = $this->offenderService->revokeAction(
                action: $action,
                administrator: $request->user(),
                reason: $request->validated('reason')
            );
        } catch (ModerationException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('admin.moderation.offenders.show', $revoked->user_id)
            ->with('status', __('moderation.messages.restriction_revoked'));
    }
}
