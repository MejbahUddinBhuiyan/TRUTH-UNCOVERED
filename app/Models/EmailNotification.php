<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Delivery record only: never stores message bodies, secrets or raw provider errors. */
class EmailNotification extends Model
{
    public const PENDING = 'pending';

    public const QUEUED = 'queued';

    public const ACCEPTED = 'accepted';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const DELIVERY_UNKNOWN = 'delivery_unknown';

    public const STATUSES = [self::PENDING, self::QUEUED, self::ACCEPTED, self::FAILED, self::SKIPPED, self::DELIVERY_UNKNOWN];

    public const EVENTS = [
        'report.status_changed', 'report.evidence_requested', 'report.organization_assigned',
        'report.progress_updated', 'report.evidence_response_received',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['id', 'user_id', 'report_id', 'dedupe_key'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'last_http_status' => 'integer',
            'is_demo' => 'boolean',
            'context' => 'array',
            'queued_at' => 'datetime',
            'accepted_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EmailNotification $notification): void {
            $notification->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }
}
