<?php

namespace App\Models;

use App\Enums\CitizenVerificationStatus;
use Database\Factories\CitizenVerificationRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A Verified Citizen badge request (Member-3). Authoritative verification state.
 *
 * Every column is set by App\Services\CitizenVerification services, never by
 * request input, so mass assignment is fully guarded.
 *
 * @property CitizenVerificationStatus $status
 */
class CitizenVerificationRequest extends Model
{
    /** @use HasFactory<CitizenVerificationRequestFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected $hidden = [
        'id', 'user_id', 'active_lock', 'review_started_by', 'reviewed_by', 'revoked_by', 'internal_note',
    ];

    protected function casts(): array
    {
        return [
            'status' => CitizenVerificationStatus::class,
            'consented_at' => 'datetime',
            'submitted_at' => 'datetime',
            'review_started_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'revoked_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $request): void {
            if (empty($request->uuid)) {
                $request->uuid = (string) Str::uuid();
            }
        });

        // Short human reference, derived from the id after insert.
        static::created(function (self $request): void {
            if ($request->public_reference === null) {
                $request->public_reference = 'TU-VER-'.str_pad((string) $request->id, 6, '0', STR_PAD_LEFT);
                $request->saveQuietly();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function reviewStarter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'review_started_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /**
     * The current (not yet erased) document. Erased rows stay for history.
     */
    public function document(): HasOne
    {
        return $this->hasOne(CitizenVerificationDocument::class, 'verification_request_id')->latestOfMany();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CitizenVerificationDocument::class, 'verification_request_id')->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(CitizenVerificationEvent::class, 'verification_request_id')
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }
}
