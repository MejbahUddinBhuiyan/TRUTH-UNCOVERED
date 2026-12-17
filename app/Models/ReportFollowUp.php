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
    ];

    protected $hidden = ['id', 'report_id', 'user_id', 'idempotency_key'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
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
}
