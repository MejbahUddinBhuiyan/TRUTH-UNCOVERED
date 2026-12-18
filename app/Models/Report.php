<?php

namespace App\Models;

use App\Enums\CaseStage;
use App\Enums\IdentityDisplayMode;
use App\Enums\ModerationVisibility;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'institution_id',
        'institution_name',
        'title',
        'category',
        'bribe_amount',
        'description',
        'incident_date',
        'incident_time',
        'division',
        'district',
        'upazila_or_location',
        'latitude',
        'longitude',
        'identity_preference',
        'client_draft_uuid',
    ];

    // Monetary input has no public or aggregate authorization in this part.
    protected $hidden = ['bribe_amount'];

    protected function casts(): array
    {
        return [
            'category' => ReportCategory::class,
            'bribe_amount' => 'decimal:2',
            'status' => ReportStatus::class,
            'case_stage' => CaseStage::class,
            'case_stage_version' => 'integer',
            'moderation_visibility' => ModerationVisibility::class,
            'identity_preference' => IdentityDisplayMode::class,
            'incident_date' => 'date',
            'submitted_at' => 'datetime',
            'moderation_hidden_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Report $report): void {
            if (empty($report->uuid)) {
                $report->uuid = (string) Str::uuid();
            }

            if ($report->status === null) {
                $report->status = ReportStatus::Draft;
            }

            if ($report->identity_preference === null) {
                $report->identity_preference = IdentityDisplayMode::Anonymous;
            }

            if ($report->moderation_visibility === null) {
                $report->moderation_visibility = ModerationVisibility::Visible;
            }
        });
    }

    /**
     * Route bindings always use the non-sequential UUID.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ReportStatusHistory::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function evidenceItems(): HasMany
    {
        return $this->hasMany(EvidenceItem::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(ReportFollowUp::class)->orderBy('submitted_at')->orderBy('id');
    }

    /** Historical workflow values are projected without rewriting old records. */
    /** Structured evidence requests (Multi-Admin Verification). */
    public function evidenceRequests(): HasMany
    {
        return $this->hasMany(ReportEvidenceRequest::class)->latest('created_at')->latest('id');
    }

    public function organizationAssignments(): HasMany
    {
        return $this->hasMany(ReportOrganizationAssignment::class)->latest('assigned_at')->latest('id');
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(ReportOrganizationAssignment::class)->whereNotNull('active_lock');
    }

    public function reviewDecisions(): HasMany
    {
        return $this->hasMany(ReportReviewDecision::class)->latest('created_at')->latest('id');
    }

    /** Documented outcome (Impact Stories). */
    public function caseOutcome(): HasOne
    {
        return $this->hasOne(CaseOutcome::class);
    }

    public function impactStories(): HasMany
    {
        return $this->hasMany(ImpactStory::class);
    }

    public function effectiveCaseStage(): ?CaseStage
    {
        if ($this->isDraft()) {
            return null;
        }

        return $this->case_stage ?? CaseStage::fromReportStatus($this->status);
    }

    public function publicationReview(): HasOne
    {
        return $this->hasOne(PublicationReview::class);
    }

    public function publicSummary(): HasOne
    {
        return $this->hasOne(PublicCaseSummary::class, 'reference', 'reference');
    }

    public function flags(): HasMany
    {
        return $this->hasMany(ReportFlag::class);
    }

    public function moderationCases(): HasMany
    {
        return $this->hasMany(ModerationCase::class)->latest('queued_at')->latest('id');
    }

    public function activeModerationCase(): HasOne
    {
        return $this->hasOne(ModerationCase::class)
            ->whereNotNull('active_lock_report_id');
    }

    public function moderationDecisions(): HasMany
    {
        return $this->hasMany(ModerationDecision::class)->orderBy('created_at')->orderBy('id');
    }

    public function moderationHiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderation_hidden_by');
    }

    public function isModerationHidden(): bool
    {
        return $this->moderation_visibility === ModerationVisibility::Hidden;
    }

    public function isDraft(): bool
    {
        return $this->status === ReportStatus::Draft;
    }

    public function isEditable(): bool
    {
        return $this->status?->isEditableByReporter() ?? false;
    }

    public function isDeletable(): bool
    {
        return $this->status?->isDeletableByReporter() ?? false;
    }

    public function isSubmitted(): bool
    {
        return $this->status?->isSubmitted() ?? false;
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /**
     * @param  array{search?: ?string, status?: ?string, category?: ?string, division?: ?string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $term = trim((string) ($filters['search'] ?? ''));

        if ($term !== '') {
            $pattern = '%'.$term.'%';
            $query->where(function (Builder $builder) use ($pattern): void {
                $builder
                    ->where('title', 'like', $pattern)
                    ->orWhere('reference', 'like', $pattern)
                    ->orWhere('institution_name', 'like', $pattern)
                    ->orWhere('description', 'like', $pattern);
            });
        }

        foreach (['status', 'category', 'division'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        return $query;
    }

    /**
     * Extended administrator queue filters (Multi-Admin Verification).
     * Every value is validated by the controller before reaching this scope.
     */
    public function scopeAdminQueueFilter(Builder $query, array $filters): Builder
    {
        $reference = trim((string) ($filters['reference'] ?? ''));
        if ($reference !== '') {
            $query->where('reference', 'like', '%'.$reference.'%');
        }
        $title = trim((string) ($filters['title'] ?? ''));
        if ($title !== '') {
            $query->where('title', 'like', '%'.$title.'%');
        }
        if (! empty($filters['district'])) {
            $query->where('district', $filters['district']);
        }
        if (! empty($filters['date_from'])) {
            $query->where('submitted_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
        }
        if (! empty($filters['date_to'])) {
            $query->where('submitted_at', '<', Carbon::parse($filters['date_to'])->addDay()->startOfDay());
        }
        if (! empty($filters['organization'])) {
            $query->whereHas('activeAssignment.organization', fn (Builder $q) => $q->where('uuid', $filters['organization']));
        }
        match ($filters['assignment'] ?? null) {
            'active' => $query->whereHas('activeAssignment'),
            'unassigned' => $query->whereDoesntHave('activeAssignment'),
            default => null,
        };
        match ($filters['evidence_request'] ?? null) {
            'pending', 'responded' => $query->whereHas('evidenceRequests', fn (Builder $q) => $q->where('status', $filters['evidence_request'])),
            'any_open' => $query->whereHas('evidenceRequests', fn (Builder $q) => $q->whereIn('status', ReportEvidenceRequest::OPEN_STATUSES)),
            'none' => $query->whereDoesntHave('evidenceRequests'),
            default => null,
        };

        return $query;
    }
}
