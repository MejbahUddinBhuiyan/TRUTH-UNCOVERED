<?php

namespace App\Services\Reports;

use App\Enums\CaseStage;
use App\Enums\ReportStatus;
use App\Exceptions\ReportStateException;
use App\Models\Report;
use App\Models\ReportFollowUp;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ReportFollowUpService
{
    public const MAX_REQUEST_BYTES = 65536;

    public const MIN_CONTENT_LENGTH = 10;

    public const MAX_CONTENT_LENGTH = 10000;

    public static function normalizeContent(string $content): string
    {
        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $content) ?? trim($content);
    }

    /**
     * The report row is the shared lock for case transitions and follow-ups.
     * No parent save/touch is performed: the original report remains unchanged.
     *
     * @param  array<string, mixed>  $input
     * @return array{follow_up: ReportFollowUp, created: bool}
     */
    public function submit(Report $report, User $user, array $input): array
    {
        $content = $input['content'] ?? null;
        $key = $input['idempotency_key'] ?? null;
        $data = Validator::make([
            'content' => is_string($content) ? self::normalizeContent($content) : $content,
            'idempotency_key' => is_string($key) ? strtolower($key) : $key,
        ], [
            'content' => ['required', 'string', 'min:'.self::MIN_CONTENT_LENGTH, 'max:'.self::MAX_CONTENT_LENGTH],
            'idempotency_key' => ['required', 'uuid'],
        ])->validate();

        return DB::transaction(function () use ($report, $user, $data): array {
            $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            // Recheck ownership after obtaining the same lock used by stage changes.
            if ($user->isAdmin() || $current->user_id !== $user->getKey()) {
                throw new AuthorizationException(__('cases.errors.owner_required'));
            }

            if ($current->isDraft() || ! is_string($current->reference)
                || trim($current->reference) === '' || $current->submitted_at === null) {
                throw new ReportStateException(__('cases.errors.follow_up_unavailable'), 409);
            }

            $existing = ReportFollowUp::query()
                ->where('report_id', $current->getKey())
                ->where('user_id', $user->getKey())
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            // A receipt retry remains safe after a case closes; it creates no new work.
            if ($existing !== null) {
                if ($existing->content !== $data['content']) {
                    throw new ReportStateException(__('cases.errors.follow_up_conflict'), 409);
                }

                return ['follow_up' => $existing, 'created' => false];
            }

            if (in_array($current->status, [ReportStatus::Closed, ReportStatus::Rejected], true)
                || $current->effectiveCaseStage() === CaseStage::Closed) {
                throw new ReportStateException(__('cases.errors.follow_up_closed'), 409);
            }

            $followUp = ReportFollowUp::create([
                'report_id' => $current->getKey(),
                'user_id' => $user->getKey(),
                'content' => $data['content'],
                'idempotency_key' => $data['idempotency_key'],
                'submitted_at' => now(),
            ]);

            return ['follow_up' => $followUp, 'created' => true];
        }, 3);
    }
}
