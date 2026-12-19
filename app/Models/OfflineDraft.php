<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfflineDraft extends Model
{
    protected $fillable = [
        'client_uuid',
        'payload',
        'client_version',
        'status',
        'last_synced_at',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'client_version' => 'integer',
            'last_synced_at' => 'datetime',
            'submitted_at' => 'datetime',
            'sync_manifest' => 'encrypted:array',
            'submission_receipt' => 'encrypted:array',
        ];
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
