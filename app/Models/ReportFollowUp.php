<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A linked submission, never an independent report or duplicate-detection candidate. */
class ReportFollowUp extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'report_id', 'user_id', 'content', 'idempotency_key', 'submitted_at',
        'approval_status', 'useful_approved_at', 'useful_approved_by', 'approval_reason',
    ];

    protected $hidden = ['id', 'report_id', 'user_id', 'idempotency_key', 'useful_approved_by', 'approval_reason'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'useful_approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReportFollowUp $followUp): void {
            if (empty($followUp->uuid)) {
                $followUp->uuid = (string) Str::uuid();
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'useful_approved_by');
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved' && $this->useful_approved_at !== null;
    }
}
