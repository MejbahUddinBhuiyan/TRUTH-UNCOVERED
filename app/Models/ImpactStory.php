<?php

namespace App\Models;

use App\Enums\ModerationVisibility;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ImpactStory extends Model
{
    public const DRAFT = 'draft';

    public const PENDING_REVIEW = 'pending_review';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const APPROVED = 'approved';

    public const PUBLISHED = 'published';

    public const REJECTED = 'rejected';

    public const ARCHIVED = 'archived';

    public const STATUSES = [self::DRAFT, self::PENDING_REVIEW, self::CHANGES_REQUESTED, self::APPROVED, self::PUBLISHED, self::REJECTED, self::ARCHIVED];

    public const EDITABLE = [self::DRAFT, self::CHANGES_REQUESTED];

    /** Case statuses that may carry an impact story. */
    public const ELIGIBLE_REPORT_STATUSES = [ReportStatus::ActionTaken, ReportStatus::Closed];

    public const CHECKLIST = [
        'no_reporter_identity', 'no_private_contact', 'no_internal_reference', 'no_private_evidence',
        'no_unsupported_allegations', 'no_identifying_details', 'outcome_accurate', 'disclosure_authorized',
    ];

    /** Fields shown publicly; the approval hash covers exactly these. */
    public const PUBLIC_FIELDS = [
        'category', 'location_en', 'location_bn', 'outcome_date',
        'title_en', 'summary_en', 'challenge_en', 'action_en', 'outcome_en', 'impact_en',
        'title_bn', 'summary_bn', 'challenge_bn', 'action_bn', 'outcome_bn', 'impact_bn',
    ];

    public const SECTIONS = ['challenge', 'action', 'outcome', 'impact'];

    protected $guarded = ['id'];

    protected $hidden = ['id', 'report_id', 'case_outcome_id', 'author_id', 'reviewer_id', 'active_lock', 'privacy_checklist', 'content_hash', 'approved_hash'];

    protected function casts(): array
    {
        return [
            'outcome_date' => 'date',
            'privacy_checklist' => 'array',
            'version' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ImpactStory $story): void {
            $story->uuid ??= (string) Str::uuid();
            $story->slug ??= self::makeSlug((string) $story->title_en);
        });
        static::saving(function (ImpactStory $story): void {
            $story->content_hash = $story->computeContentHash();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public static function makeSlug(string $title): string
    {
        // Keep draft text out of permanent share links, even after a title edit.
        return 'impact-story-'.Str::lower(Str::random(24));
    }

    public function computeContentHash(): string
    {
        $values = [];
        foreach (self::PUBLIC_FIELDS as $field) {
            $value = $this->getAttribute($field);
            $values[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) ($value ?? '');
        }

        return hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE));
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class)->withTrashed();
    }

    public function caseOutcome(): BelongsTo
    {
        return $this->belongsTo(CaseOutcome::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ImpactStoryReview::class)->latest('created_at')->latest('id');
    }

    /**
     * The single source of truth for public visibility. A story is public only
     * while it is published, its published content is exactly the approved
     * content, and the underlying case and documented outcome still qualify.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('impact_stories.status', self::PUBLISHED)
            ->where('impact_stories.published_at', '<=', now())
            ->whereNotNull('impact_stories.approved_hash')
            ->whereColumn('impact_stories.content_hash', 'impact_stories.approved_hash')
            ->whereHas('report', fn (Builder $report) => $report->whereNull('deleted_at')
                ->where('moderation_visibility', ModerationVisibility::Visible->value)
                ->whereIn('status', array_map(fn (ReportStatus $s) => $s->value, self::ELIGIBLE_REPORT_STATUSES)))
            ->whereHas('caseOutcome', fn (Builder $outcome) => $outcome->where('verification_status', CaseOutcome::APPROVED)
                ->whereColumn('case_outcomes.report_id', 'impact_stories.report_id'));
    }

    public function localized(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $value = $this->getAttribute($field.'_'.$locale);

        return filled($value) ? $value : $this->getAttribute($field.'_en');
    }

    public function categoryLabel(): string
    {
        return ReportCategory::tryFrom($this->category)?->label() ?? $this->category;
    }

    public function requiresAnotherReviewer(User $reviewer): bool
    {
        // The creator and the last editor must not sign off on their own work.
        return (int) $this->author_id === (int) $reviewer->getKey()
            || (int) $this->reviews()->where('action', 'edited')->reorder('id', 'desc')->value('actor_id') === (int) $reviewer->getKey();
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }
}
