<?php

namespace App\Enums;

enum CivicContributionType: string
{
    case ApprovedFollowUp = 'approved_follow_up';
    case ApprovedArticle = 'approved_article';
    case AdminAdjustment = 'admin_adjustment';

    /**
     * @return list<string>
     */
    public static function earnableValues(): array
    {
        return [
            self::ApprovedFollowUp->value,
            self::ApprovedArticle->value,
        ];
    }

    public function points(): int
    {
        return match ($this) {
            self::ApprovedFollowUp => (int) config('civic_rewards.points.approved_follow_up', 10),
            self::ApprovedArticle => (int) config('civic_rewards.points.approved_article', 25),
            self::AdminAdjustment => 0,
        };
    }

    public function label(): string
    {
        return __('civic_rewards.contribution_types.'.$this->value);
    }
}
