<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrustScoreAuditLog extends Model
{
    protected $fillable = [
        'institution_id',
        'triggered_by',
        'reason',
        'previous_result',
        'new_result',
        'changed',
        'calculation_version',
    ];

    protected function casts(): array
    {
        return [
            'previous_result' => 'array',
            'new_result' => 'array',
            'changed' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
