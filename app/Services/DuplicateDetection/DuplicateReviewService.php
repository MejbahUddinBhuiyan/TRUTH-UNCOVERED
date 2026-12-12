<?php

namespace App\Services\DuplicateDetection;

use App\Exceptions\DuplicateDetection\DuplicateAlreadyReviewed;
use App\Jobs\DetectDuplicateReportsJob;
use App\Models\DuplicateDetectionRun;
use App\Models\DuplicateReportLink;
use App\Models\DuplicateReportMatch;
use App\Models\DuplicateReviewEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Human decisions. This is the ONLY place a suggestion becomes
 * confirmed/dismissed. It never touches report status, publication,
 * evidence, reporters or trust scores.
 */
class DuplicateReviewService
{
    public const CONFIRM = 'confirm';

    public const DISMISS = 'dismiss';

    public const KEEP_PENDING = 'keep_pending';

    public function decide(DuplicateReportMatch $match, User $admin, string $decision, ?string $note): DuplicateReportMatch
    {
        return DB::transaction(function () use ($match, $admin, $decision, $note): DuplicateReportMatch {
            $locked = DuplicateReportMatch::query()->whereKey($match->id)->lockForUpdate()->firstOrFail();

            // Concurrent-decision protection: a decided pair is final.
            if (! $locked->isPending()) {
                throw new DuplicateAlreadyReviewed;
            }

            $note = $note !== null ? trim($note) : null;
            $from = $locked->review_status;

            if ($decision === self::KEEP_PENDING) {
                $this->record($locked, $admin, 'left_pending', $from, $from, $note);

                return $locked;
            }

            $to = $decision === self::CONFIRM ? DuplicateReportMatch::CONFIRMED : DuplicateReportMatch::DISMISSED;

            $locked->forceFill([
                'review_status' => $to,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            if ($decision === self::CONFIRM) {
                DuplicateReportLink::create([
                    'report_a_id' => $locked->report_a_id,
                    'report_b_id' => $locked->report_b_id,
                    'match_id' => $locked->id,
                    'linked_by' => $admin->id,
                    'note' => (string) $note,
                    'linked_at' => now(),
                ]);
            }

            $this->record($locked, $admin, $decision === self::CONFIRM ? 'confirmed' : 'dismissed', $from, $to, $note);

            return $locked;
        }, 3);
    }

    /**
     * Re-queue a failed analysis. Content is unchanged, so the same run row
     * is reused; its counters stay as an honest history.
     */
    public function retry(DuplicateDetectionRun $run, User $admin): bool
    {
        if (! $run->isFailed()) {
            return false;
        }

        $run->forceFill(['processing_status' => DuplicateDetectionRun::PENDING])->save();
        Log::info('duplicate.retry', ['run_id' => $run->id, 'admin_id' => $admin->id]);
        DetectDuplicateReportsJob::dispatch($run->report_id);

        return true;
    }

    private function record(DuplicateReportMatch $match, User $admin, string $action, ?string $from, ?string $to, ?string $note): void
    {
        DuplicateReviewEvent::create([
            'match_id' => $match->id,
            'admin_id' => $admin->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
