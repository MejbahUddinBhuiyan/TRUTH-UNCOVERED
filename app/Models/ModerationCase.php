<?php

namespace App\Models;

use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use Database\Factories\ModerationCaseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ModerationCase extends Model
{
    /** @use HasFactory<ModerationCaseFactory> */
    use HasFactory;

    protected $fillable = [
        'report_id',
        'status',
        'priority',
        'eligible_flag_count',
        'threshold_at_creation',
        'assigned_admin_id',
        'active_lock_report_id',
        'version',
        'queued_at',
        'reviewed_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ModerationStatus::class,
            'priority' => ModerationPriority::class,
            'eligible_flag_count' => 'integer',
            'threshold_at_creation' => 'integer',
            'version' => 'integer',
            'queued_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ModerationCase $case): void {
            if (empty($case->uuid)) {
                $case->uuid = (string) Str::uuid();
            }
            if ($case->queued_at === null) {
                $case->queued_at = now();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }

    public function flags(): HasMany
    {
        return $this->hasMany(ReportFlag::class)->latest('created_at')->latest('id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(ModerationDecision::class)->orderBy('created_at')->orderBy('id');
    }

    public function userActions(): HasMany
    {
        return $this->hasMany(UserModerationAction::class, 'related_moderation_case_id');
    }

    public function isUnresolved(): bool
    {
        return $this->status?->isUnresolved() ?? false;
    }

    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ModerationStatus::PendingReview->value,
            ModerationStatus::UnderReview->value,
        ]);
    }
}
