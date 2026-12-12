<?php

namespace App\Models;

use App\Enums\EvidenceAccessAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only chain-of-custody entry. Never updated, never deleted by the app.
 */
class EvidenceAccessLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'evidence_item_id',
        'user_id',
        'action',
        'channel',
    ];

    protected function casts(): array
    {
        return [
            'action' => EvidenceAccessAction::class,
            'created_at' => 'datetime',
        ];
    }

    public function evidenceItem(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
