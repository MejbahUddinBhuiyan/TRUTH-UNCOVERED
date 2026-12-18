<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ModerationAction;
use App\Enums\UserModerationActionType;
use App\Exceptions\ModerationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateReportRequest;
use App\Http\Requests\Admin\ModerationQueueFilterRequest;
use App\Http\Requests\Admin\OffenderActionRequest;
use App\Http\Requests\Admin\RevokeModerationActionRequest;
use App\Models\ModerationCase;
use App\Models\User;
use App\Models\UserModerationAction;
use App\Services\Moderation\ModerationDecisionService;
use App\Services\Moderation\RepeatOffenderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModerationAdminController extends Controller
{
    public function __construct(
        private readonly ModerationDecisionService $decisionService,
        private readonly RepeatOffenderService $offenderService
    ) {}

    public function queue(ModerationQueueFilterRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $query = ModerationCase::query()
            ->with(['report:id,uuid,reference,title,category,status,moderation_visibility']);

        foreach (['priority', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $cases = $query
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 ELSE 3 END")
            ->orderByDesc('eligible_flag_count')
            ->paginate(15);

        return response()->json([
            'data' => $cases->getCollection()->map(fn (ModerationCase $c) => [
                'uuid' => $c->uuid,
                'status' => $c->status->value,
                'priority' => $c->priority->value,
                'eligible_flag_count' => $c->eligible_flag_count,
                'version' => $c->version,
                'queued_at' => $c->queued_at?->toIso8601String(),
                'report' => [
                    'uuid' => $c->report?->uuid,
                    'reference' => $c->report?->reference,
                    'title' => $c->report?->title,
                    'category' => $c->report?->category?->value,
                    'moderation_visibility' => $c->report?->moderation_visibility?->value,
                ],
            ])->values(),
            'meta' => [
                'current_page' => $cases->currentPage(),
                'last_page' => $cases->lastPage(),
                'total' => $cases->total(),
            ],
        ]);
    }

    public function show(ModerationCase $moderationCase): JsonResponse
    {
        $moderationCase->load([
            'report:id,uuid,reference,title,category,status,moderation_visibility',
            'flags:id,moderation_case_id,reason,additional_details,review_status,created_at',
            'decisions:id,moderation_case_id,action,previous_visibility,new_visibility,decision_reason,confirms_violation,created_at',
        ]);

        return response()->json([
            'data' => [
                'uuid' => $moderationCase->uuid,
                'status' => $moderationCase->status->value,
                'priority' => $moderationCase->priority->value,
                'eligible_flag_count' => $moderationCase->eligible_flag_count,
                'version' => $moderationCase->version,
                'report' => $moderationCase->report,
                'flags' => $moderationCase->flags->map(fn ($f) => [
                    'reason' => $f->reason->value,
                    'additional_details' => $f->additional_details,
                    'review_status' => $f->review_status->value,
                    'created_at' => $f->created_at?->toIso8601String(),
                ])->values(),
                'decisions' => $moderationCase->decisions,
            ],
        ]);
    }

    public function startReview(Request $request, ModerationCase $moderationCase): JsonResponse
    {
        $validated = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        try {
            $updated = $this->decisionService->startReview(
                $moderationCase,
                $request->user(),
                (int) $validated['version']
            );
        } catch (ModerationException $exception) {
            return response()->json([
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }

        return response()->json([
            'message' => __('moderation.messages.review_started'),
            'data' => [
                'uuid' => $updated->uuid,
                'status' => $updated->status->value,
                'version' => $updated->version,
            ],
        ]);
    }

    public function decide(ModerateReportRequest $request, ModerationCase $moderationCase): JsonResponse
    {
        $data = $request->validated();
        $targetUser = ! empty($data['target_user_id']) ? User::find($data['target_user_id']) : null;

        try {
            $decision = $this->decisionService->decide(
                case: $moderationCase,
                administrator: $request->user(),
                action: ModerationAction::from($data['action']),
                reason: $data['reason'],
                expectedVersion: (int) $data['version'],
                confirmViolation: (bool) ($data['confirm_violation'] ?? false),
                violationScope: $data['violation_scope'] ?? null,
                targetUser: $targetUser
            );
        } catch (ModerationException $exception) {
            return response()->json([
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }

        return response()->json([
            'message' => __('moderation.messages.decision_recorded'),
            'data' => [
                'action' => $decision->action->value,
                'previous_visibility' => $decision->previous_visibility->value,
                'new_visibility' => $decision->new_visibility->value,
                'confirms_violation' => $decision->confirms_violation,
                'case_status' => $decision->moderationCase->status->value,
                'case_version' => $decision->moderationCase->version,
            ],
        ]);
    }

    public function offenders(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'in:restricted,recommended'],
        ]);

        $offenders = $this->offenderService->offendersQuery($filters)->paginate(15);

        return response()->json([
            'data' => $offenders->getCollection()->map(fn (User $u) => [
                'id' => $u->id,
                'account_reference' => 'USR-'.str_pad((string) $u->id, 5, '0', STR_PAD_LEFT),
                'confirmed_violations_count' => (int) $u->confirmed_violations_count,
                'warnings_count' => (int) $u->warnings_count,
                'active_restrictions_count' => (int) $u->active_restrictions_count,
                'recommendation' => $this->offenderService->recommendationLevel((int) $u->confirmed_violations_count),
            ])->values(),
            'meta' => [
                'current_page' => $offenders->currentPage(),
                'last_page' => $offenders->lastPage(),
                'total' => $offenders->total(),
            ],
        ]);
    }

    public function storeUserAction(OffenderActionRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();
        $relatedCase = ! empty($data['related_case_uuid'])
            ? ModerationCase::where('uuid', $data['related_case_uuid'])->first()
            : null;

        try {
            $action = $this->offenderService->issueAction(
                targetUser: $user,
                administrator: $request->user(),
                type: UserModerationActionType::from($data['action']),
                reason: $data['reason'],
                durationDays: isset($data['duration_days']) ? (int) $data['duration_days'] : null,
                relatedCase: $relatedCase
            );
        } catch (ModerationException $exception) {
            return response()->json([
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }

        return response()->json([
            'message' => __('moderation.messages.user_action_recorded'),
            'data' => [
                'id' => $action->id,
                'action_type' => $action->action_type->value,
                'expires_at' => $action->expires_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function revokeUserAction(RevokeModerationActionRequest $request, UserModerationAction $action): JsonResponse
    {
        try {
            $revoked = $this->offenderService->revokeAction(
                action: $action,
                administrator: $request->user(),
                reason: $request->validated('reason')
            );
        } catch (ModerationException $exception) {
            return response()->json([
                'code' => $exception->errorCode,
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }

        return response()->json([
            'message' => __('moderation.messages.restriction_revoked'),
            'data' => [
                'id' => $revoked->id,
                'revoked_at' => $revoked->revoked_at?->toIso8601String(),
            ],
        ]);
    }
}
