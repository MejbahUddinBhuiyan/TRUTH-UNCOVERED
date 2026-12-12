<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only administrative events. Ordinary admin routes never update or delete them. */
class AdminAuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_id', 'report_id', 'action', 'subject_type', 'subject_id', 'subject_reference',
        'previous_state', 'new_state', 'reason', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_state' => 'array',
            'new_state' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }
}
