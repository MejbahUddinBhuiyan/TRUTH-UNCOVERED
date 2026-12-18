<?php

namespace App\Services\ImpactStories;

use App\Enums\ModerationVisibility;
use App\Enums\ReportStatus;
use App\Models\CaseOutcome;
use App\Models\ImpactStory as Story;
use App\Models\ImpactStoryReview;
use App\Models\Report;
use App\Models\User;
use App\Services\MultiAdmin\MultiAdminGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Impact story lifecycle:
 *   draft -> pending_review -> approved -> published
 *   pending_review -> changes_requested -> (edit) -> pending_review
 *   pending_review -> rejected
 *   published -> (withdraw) -> draft; any non-pending state -> archived
 *
 * Approval must come from an administrator other than the author, it pins the
 * exact public content (approved_hash), and publishing refuses anything else.
 */
class ImpactStoryService
{
    public function __construct(private readonly PublicTextPrivacyScanner $scanner) {}

    /** Reports that may receive a new story right now. */
    public function eligibleReportsQuery(): Builder
    {
        return Report::query()
            ->where('moderation_visibility', ModerationVisibility::Visible->value)
            ->whereIn('status', array_map(fn (ReportStatus $s) => $s->value, Story::ELIGIBLE_REPORT_STATUSES))
            ->whereHas('caseOutcome', fn (Builder $q) => $q->where('verification_status', CaseOutcome::APPROVED))
            ->whereDoesntHave('impactStories', fn (Builder $q) => $q->whereNotNull('active_lock'));
    }

    public function isEligible(Report $report): bool
    {
        return $this->eligibleReportsQuery()->whereKey($report->getKey())->exists();
    }

    /** @param array<string, mixed> $data */
    public function create(Report $report, User $admin, array $data): Story
    {
        MultiAdminGuard::requireAdmin($admin);

        return DB::transaction(function () use ($report, $admin, $data): Story {
            $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            if (! $this->isEligible($current)) {
                throw ValidationException::withMessages(['report' => __('impact.validation.ineligible')]);
            }
            $story = new Story($this->content($data));
            $story->forceFill([
                'report_id' => $current->getKey(),
                'case_outcome_id' => $current->caseOutcome->getKey(),
                'author_id' => $admin->getKey(),
                'status' => Story::DRAFT,
                'active_lock' => $current->getKey(),
                'privacy_checklist' => $this->checklist($data),
            ])->save();
            $story->refresh();

            $this->log($story, $admin, 'created', null, Story::DRAFT, null);
            MultiAdminGuard::audit($admin, 'impact_story.created', 'impact_story', $story->uuid, $current, [], ['story_status' => Story::DRAFT, 'version' => 1], __('impact.audit.created'));

            return $story;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function update(Story $story, User $admin, array $data, int $expectedVersion): Story
    {
        MultiAdminGuard::requireAdmin($admin);

        return $this->locked($story, $expectedVersion, function (Story $current) use ($admin, $data): Story {
            if (! $current->isEditable()) {
                throw ValidationException::withMessages(['title_en' => __('impact.validation.not_editable')]);
            }
            $current->fill($this->content($data));
            $current->privacy_checklist = $this->checklist($data);
            $current->version++;
            $current->save();
            $this->log($current, $admin, 'edited', $current->status, $current->status, null);

            return $current;
        });
    }

    public function submit(Story $story, User $admin, int $expectedVersion): Story
    {
        MultiAdminGuard::requireAdmin($admin);

        return $this->locked($story, $expectedVersion, function (Story $current) use ($admin): Story {
            if (! $current->isEditable()) {
                throw ValidationException::withMessages(['status' => __('impact.validation.transition')]);
            }
            $this->assertPublishable($current);
            $from = $current->status;
            $current->forceFill(['status' => Story::PENDING_REVIEW, 'submitted_at' => now(), 'version' => $current->version + 1])->save();
            $this->log($current, $admin, 'submitted', $from, Story::PENDING_REVIEW, null);
            MultiAdminGuard::audit($admin, 'impact_story.submitted', 'impact_story', $current->uuid, $current->report,
                ['story_status' => $from], ['story_status' => Story::PENDING_REVIEW, 'version' => $current->version], __('impact.audit.submitted'));

            return $current;
        });
    }

    /** $decision: approved | changes_requested | rejected */
    public function review(Story $story, User $reviewer, string $decision, ?string $comment, int $expectedVersion, bool $privacyConfirmed): Story
    {
        MultiAdminGuard::requireAdmin($reviewer);
        $comment = filled($comment) ? MultiAdminGuard::clean($comment) : null;
        if (! in_array($decision, [Story::APPROVED, Story::CHANGES_REQUESTED, Story::REJECTED], true)) {
            throw ValidationException::withMessages(['decision' => __('impact.validation.transition')]);
        }
        if ($decision !== Story::APPROVED && mb_strlen((string) $comment) < 10) {
            throw ValidationException::withMessages(['comment' => __('impact.validation.reason')]);
        }

        return $this->locked($story, $expectedVersion, function (Story $current) use ($reviewer, $decision, $comment, $privacyConfirmed): Story {
            if ($current->status !== Story::PENDING_REVIEW) {
                throw ValidationException::withMessages(['decision' => __('impact.validation.stale')]);
            }
            if ($current->requiresAnotherReviewer($reviewer)) {
                throw ValidationException::withMessages(['decision' => __('impact.validation.independent_review')]);
            }
            if ($decision === Story::APPROVED) {
                if (! $privacyConfirmed) {
                    throw ValidationException::withMessages(['privacy_confirmed' => __('impact.validation.reviewer_privacy')]);
                }
                $this->assertPublishable($current);
            }

            $current->forceFill([
                'status' => $decision,
                'reviewer_id' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'approved_hash' => $decision === Story::APPROVED ? $current->computeContentHash() : null,
                'active_lock' => $decision === Story::REJECTED ? null : $current->active_lock,
                'version' => $current->version + 1,
            ])->save();
            $this->log($current, $reviewer, $decision, Story::PENDING_REVIEW, $decision, $comment);
            MultiAdminGuard::audit($reviewer, 'impact_story.'.$decision, 'impact_story', $current->uuid, $current->report,
                ['story_status' => Story::PENDING_REVIEW], ['story_status' => $decision, 'version' => $current->version],
                $comment ?? __('impact.audit.approved'));

            return $current;
        });
    }

    public function publish(Story $story, User $admin, int $expectedVersion): Story
    {
        MultiAdminGuard::requireAdmin($admin);

        return $this->locked($story, $expectedVersion, function (Story $current) use ($admin): Story {
            // Only the exact approved content may go public.
            if ($current->status !== Story::APPROVED || $current->approved_hash === null
                || ! hash_equals($current->approved_hash, $current->computeContentHash())) {
                throw ValidationException::withMessages(['status' => __('impact.validation.not_approved')]);
            }
            $this->assertPublishable($current);
            $current->forceFill(['status' => Story::PUBLISHED, 'published_at' => now(), 'withdrawn_at' => null, 'version' => $current->version + 1])->save();
            $this->log($current, $admin, 'published', Story::APPROVED, Story::PUBLISHED, null);
            MultiAdminGuard::audit($admin, 'impact_story.published', 'impact_story', $current->uuid, $current->report,
                ['story_status' => Story::APPROVED], ['story_status' => Story::PUBLISHED, 'version' => $current->version], __('impact.audit.published'));

            return $current;
        });
    }

    public function withdraw(Story $story, User $admin, string $reason, int $expectedVersion): Story
    {
        return $this->unpublish($story, $admin, $reason, $expectedVersion, false);
    }

    public function archive(Story $story, User $admin, string $reason, int $expectedVersion): Story
    {
        return $this->unpublish($story, $admin, $reason, $expectedVersion, true);
    }

    /** Called when a case's documented outcome changes. */
    public function returnToDraftAfterOutcomeChange(Report $report, User $admin): void
    {
        Story::query()->where('report_id', $report->getKey())
            ->whereIn('status', [Story::PENDING_REVIEW, Story::APPROVED, Story::PUBLISHED])
            ->lockForUpdate()->get()
            ->each(function (Story $story) use ($admin): void {
                $from = $story->status;
                $story->forceFill(['status' => Story::DRAFT, 'approved_hash' => null, 'published_at' => null,
                    'withdrawn_at' => $from === Story::PUBLISHED ? now() : $story->withdrawn_at, 'version' => $story->version + 1])->save();
                $this->log($story, $admin, 'outcome_changed', $from, Story::DRAFT, __('impact.audit.outcome_changed'));
            });
    }

    /** @return list<string> */
    public function privacyIssues(Story $story): array
    {
        return $this->scanner->issues($story);
    }

    public function history(Story $story): Collection
    {
        return $story->reviews()->with('actor:id,name')->get();
    }

    private function unpublish(Story $story, User $admin, string $reason, int $expectedVersion, bool $archive): Story
    {
        MultiAdminGuard::requireAdmin($admin);
        $reason = MultiAdminGuard::clean($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => __('impact.validation.reason')]);
        }

        return $this->locked($story, $expectedVersion, function (Story $current) use ($admin, $reason, $archive): Story {
            $from = $current->status;
            if ($archive ? in_array($from, [Story::ARCHIVED, Story::PENDING_REVIEW], true) : $from !== Story::PUBLISHED) {
                throw ValidationException::withMessages(['reason' => __('impact.validation.transition')]);
            }
            $to = $archive ? Story::ARCHIVED : Story::DRAFT;
            $current->forceFill([
                'status' => $to,
                'published_at' => null,
                'approved_hash' => null, // republishing always needs a new review
                'withdrawn_at' => $from === Story::PUBLISHED ? now() : $current->withdrawn_at,
                'archived_at' => $archive ? now() : $current->archived_at,
                'active_lock' => $archive ? null : $current->active_lock,
                'version' => $current->version + 1,
            ])->save();
            $this->log($current, $admin, $archive ? 'archived' : 'withdrawn', $from, $to, $reason);
            MultiAdminGuard::audit($admin, $archive ? 'impact_story.archived' : 'impact_story.withdrawn', 'impact_story', $current->uuid, $current->report,
                ['story_status' => $from], ['story_status' => $to, 'version' => $current->version], $reason);

            return $current;
        });
    }

    private function locked(Story $story, int $expectedVersion, callable $callback): Story
    {
        return DB::transaction(function () use ($story, $expectedVersion, $callback): Story {
            $current = Story::query()->whereKey($story->getKey())->lockForUpdate()->firstOrFail();
            if ($current->version !== $expectedVersion) {
                throw ValidationException::withMessages(['version' => __('impact.validation.stale')]);
            }

            return $callback($current);
        }, 3);
    }

    private function assertPublishable(Story $story): void
    {
        $missing = [];
        foreach (['title', 'summary', 'challenge', 'action', 'outcome'] as $field) {
            foreach (['en', 'bn'] as $locale) {
                if (blank($story->getAttribute($field.'_'.$locale))) {
                    $missing[$field.'_'.$locale] = __('impact.validation.required_for_review');
                }
            }
        }
        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
        $checklist = $story->privacy_checklist ?? [];
        if (count(array_intersect(Story::CHECKLIST, array_keys(array_filter($checklist)))) !== count(Story::CHECKLIST)) {
            throw ValidationException::withMessages(['privacy_checklist' => __('impact.validation.checklist')]);
        }
        $issues = $this->scanner->issues($story);
        if ($issues !== []) {
            throw ValidationException::withMessages(['privacy' => array_map(fn ($issue) => __('impact.privacy_issues.'.$issue), $issues)]);
        }
        $this->assertCaseStillEligible($story);
    }

    private function assertCaseStillEligible(Story $story): void
    {
        $report = Report::query()->where('moderation_visibility', ModerationVisibility::Visible->value)
            ->lockForUpdate()->find($story->report_id);
        $outcome = CaseOutcome::query()->where('report_id', $story->report_id)->lockForUpdate()->find($story->case_outcome_id);
        if ($report === null || ! in_array($report->status, Story::ELIGIBLE_REPORT_STATUSES, true) || ! $outcome?->isApproved()) {
            throw ValidationException::withMessages(['report' => __('impact.validation.ineligible')]);
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function content(array $data): array
    {
        $content = [];
        foreach (Story::PUBLIC_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $content[$field] = is_string($value) && trim($value) !== '' ? MultiAdminGuard::clean($value) : ($field === 'category' ? $value : null);
            }
        }

        return $content;
    }

    /** @param array<string, mixed> $data @return array<string, bool> */
    private function checklist(array $data): array
    {
        $given = (array) ($data['privacy_checklist'] ?? []);

        return collect(Story::CHECKLIST)->mapWithKeys(fn (string $item) => [$item => (bool) ($given[$item] ?? false)])->all();
    }

    private function log(Story $story, User $actor, string $action, ?string $from, string $to, ?string $comment): void
    {
        ImpactStoryReview::create([
            'impact_story_id' => $story->getKey(), 'actor_id' => $actor->getKey(), 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'comment' => $comment,
            'content_hash' => $story->content_hash, 'story_version' => $story->version, 'created_at' => now(),
        ]);
    }
}
