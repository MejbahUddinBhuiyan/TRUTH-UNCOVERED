<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ReportEvidenceRequest extends Model
{
    public const PENDING = 'pending';

    public const RESPONDED = 'responded';

    public const REVIEWED = 'reviewed';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::PENDING, self::RESPONDED, self::REVIEWED, self::CANCELLED];

    public const OPEN_STATUSES = [self::PENDING, self::RESPONDED];

    protected $guarded = ['id'];

    protected $hidden = ['id', 'report_id', 'requested_by', 'closed_by', 'active_lock', 'internal_note'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'responded_at' => 'datetime',
            'closed_at' => 'datetime',
            'version' => 'integer',
            'response_evidence_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReportEvidenceRequest $request): void {
            $request->uuid ??= (string) Str::uuid();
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

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }
}
