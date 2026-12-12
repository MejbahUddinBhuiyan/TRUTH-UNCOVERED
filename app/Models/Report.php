<?php

namespace App\Models;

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

    protected function casts(): array
    {
        return [
            'category' => ReportCategory::class,
            'status' => ReportStatus::class,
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
}
