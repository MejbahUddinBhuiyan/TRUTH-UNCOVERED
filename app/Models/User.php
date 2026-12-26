<?php

namespace App\Models;

use App\Exceptions\OfflineWorkspaceConflict;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use LogicException;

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
        'offline_account_id',
        'offline_access_revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'citizen_verified_at' => 'datetime',
            'offline_access_revoked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            // Never derive this identity from an email, reusable numeric ID, or input.
            $user->offline_account_id = (string) Str::uuid();
        });
        static::updating(function (User $user): void {
            if ($user->isDirty('offline_account_id')) {
                throw new LogicException('The offline account identity is immutable.');
            }
        });
    }

    public function offlineAccountId(): string
    {
        if (! is_string($this->offline_account_id) || ! Str::isUuid($this->offline_account_id)
            || $this->offline_access_revoked_at !== null) {
            throw new OfflineWorkspaceConflict('ACCOUNT_CHANGED');
        }

        return $this->offline_account_id;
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

    public function civicPointTransactions(): HasMany
    {
        return $this->hasMany(CivicPointTransaction::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class);
    }

    public function activeUserBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class)->whereNull('revoked_at');
    }

    public function leaderboardPreference(): HasOne
    {
        return $this->hasOne(LeaderboardPreference::class);
    }

    public function civicPointsTotal(): int
    {
        return max(0, (int) $this->civicPointTransactions()->sum('points'));
    }

    public function authoredArticles(): HasMany
    {
        return $this->hasMany(Article::class, 'author_id');
    }

    public function topicSubscriptions(): HasMany
    {
        return $this->hasMany(TopicSubscription::class);
    }

    public function followedTopics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'topic_subscriptions')->withTimestamps();
    }

    public function contributorApprovals(): HasMany
    {
        return $this->hasMany(ContributorApproval::class);
    }

    public function activeContributorApproval(): HasOne
    {
        return $this->hasOne(ContributorApproval::class)->whereNull('revoked_at')->latestOfMany('approved_at');
    }

    public function isApprovedContributor(): bool
    {
        return ! $this->isAdmin() && $this->contributorApprovals()->whereNull('revoked_at')->exists();
    }

    public function articleNotificationDeliveries(): HasMany
    {
        return $this->hasMany(ArticleNotificationDelivery::class);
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
