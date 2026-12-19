<?php

namespace App\Enums;

/**
 * States of a Verified Citizen badge request (Member-3).
 *
 *   pending ──> under_review ──> approved ──> revoked
 *      │              └────────> rejected
 *      └──> cancelled
 *
 * rejected, cancelled and revoked are final for that request. A citizen may
 * open a NEW request afterwards; an old request is never "restored".
 */
enum CitizenVerificationStatus: string
{
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Revoked = 'revoked';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Pending => [self::UnderReview, self::Cancelled],
            self::UnderReview => [self::Approved, self::Rejected],
            self::Approved => [self::Revoked],
            self::Rejected, self::Cancelled, self::Revoked => [],
        };
    }

    public function canMoveTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    /**
     * Active requests block a second request by the same citizen.
     */
    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::UnderReview;
    }

    public function label(): string
    {
        return __('verification.statuses.'.$this->value);
    }

    /**
     * Tailwind classes for the status pill.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'border-amber-200 bg-amber-50 text-amber-800',
            self::UnderReview => 'border-sky-200 bg-sky-50 text-sky-800',
            self::Approved => 'border-emerald-200 bg-emerald-50 text-emerald-800',
            self::Rejected => 'border-rose-200 bg-rose-50 text-rose-800',
            self::Cancelled => 'border-slate-200 bg-slate-50 text-slate-700',
            self::Revoked => 'border-orange-200 bg-orange-50 text-orange-800',
        };
    }
}
