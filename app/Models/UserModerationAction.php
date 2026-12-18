<?php

namespace App\Models;

use App\Enums\UserModerationActionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserModerationAction extends Model
{
    protected $fillable = [
        'user_id',
        'administrator_id',
        'related_moderation_case_id',
        'action_type',
        'reason',
        'starts_at',
        'expires_at',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'action_type' => UserModerationActionType::class,
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrator_id');
    }

    public function relatedCase(): BelongsTo
    {
        return $this->belongsTo(ModerationCase::class, 'related_moderation_case_id');
    }

    public function revokedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function isCurrentlyActive(): bool
    {
        if (! $this->action_type?->isRestriction()) {
            return false;
        }

        if ($this->revoked_at !== null) {
            return false;
        }

        if ($this->starts_at !== null && $this->starts_at->isFuture()) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    public function scopeActiveRestrictions(Builder $query): Builder
    {
        return $query
            ->whereIn('action_type', [
                UserModerationActionType::TemporaryReportingRestriction->value,
                UserModerationActionType::TemporaryFlaggingRestriction->value,
            ])
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function (Builder $builder): void {
                $builder->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }
}
