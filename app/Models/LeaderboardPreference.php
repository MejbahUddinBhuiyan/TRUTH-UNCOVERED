<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaderboardPreference extends Model
{
    protected $fillable = [
        'user_id',
        'is_public',
        'public_display_name',
        'consent_recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'consent_recorded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
