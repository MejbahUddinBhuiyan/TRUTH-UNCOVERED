<?php

namespace App\Models;

use App\Enums\CivicContributionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CivicContributionApproval extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'contribution_type',
        'contribution_reference',
        'approval_status',
        'approved_by',
        'approved_at',
        'decision_reason',
        'invalidated_by',
        'invalidated_at',
        'invalidation_reason',
        'reapproval_blocked',
    ];

    protected function casts(): array
    {
        return [
            'contribution_type' => CivicContributionType::class,
            'approved_at' => 'datetime',
            'invalidated_at' => 'datetime',
            'reapproval_blocked' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $approval): void {
            if (empty($approval->uuid)) {
                $approval->uuid = (string) Str::uuid();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function invalidator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invalidated_by');
    }
}
