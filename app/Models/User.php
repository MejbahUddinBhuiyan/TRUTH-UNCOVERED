<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'citizen_verified_at' => 'datetime',
        ];
    }

    /**
     * Trust Score administrators. Set only via `php artisan trust:make-admin`.
     */
    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    /**
     * Verified Citizen badge (Member-3). True only while an approved, unrevoked
     * verification exists. citizen_verified_at is written exclusively by
     * VerificationReviewService inside the approval/revocation transaction; it
     * is not fillable and is unrelated to email_verified_at.
     */
    public function isVerifiedCitizen(): bool
    {
        return $this->citizen_verified_at !== null;
    }

    public function citizenVerificationRequests(): HasMany
    {
        return $this->hasMany(CitizenVerificationRequest::class);
    }

    public function latestCitizenVerificationRequest(): HasOne
    {
        return $this->hasOne(CitizenVerificationRequest::class)->latestOfMany();
    }

    public function offlineDrafts(): HasMany
    {
        return $this->hasMany(OfflineDraft::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function reportFlags(): HasMany
    {
        return $this->hasMany(ReportFlag::class, 'flagged_by_user_id');
    }

    public function moderationActions(): HasMany
    {
        return $this->hasMany(UserModerationAction::class)->latest('created_at')->latest('id');
    }

    public function activeModerationRestrictions(): HasMany
    {
        return $this->hasMany(UserModerationAction::class)->activeRestrictions();
    }

    public function confirmedModerationViolations(): HasMany
    {
        return $this->hasMany(ModerationDecision::class, 'target_user_id')
            ->where('confirms_violation', true)
            ->whereNull('overturned_at');
    }
}
