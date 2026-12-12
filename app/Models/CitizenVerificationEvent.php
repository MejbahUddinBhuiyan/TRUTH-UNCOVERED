<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only verification history entry. Never updated or deleted by the app.
 * Never contains image bytes, NID numbers or keys.
 */
class CitizenVerificationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'verification_request_id', 'actor_user_id', 'event_type', 'previous_status', 'new_status', 'reason',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function verificationRequest(): BelongsTo
    {
        return $this->belongsTo(CitizenVerificationRequest::class, 'verification_request_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function label(): string
    {
        return __('verification.events.'.$this->event_type);
    }
}
