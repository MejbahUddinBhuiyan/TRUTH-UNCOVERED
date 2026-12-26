<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Badge extends Model
{
    protected $fillable = [
        'code',
        'name_en',
        'name_bn',
        'description_en',
        'description_bn',
        'requirement_type',
        'threshold',
        'icon_key',
        'color_token',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'threshold' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class);
    }

    public function localizedName(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' ? $this->name_bn : $this->name_en;
    }

    public function localizedDescription(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' ? $this->description_bn : $this->description_en;
    }

    public function localizedRequirement(?string $locale = null): string
    {
        return __('civic_rewards.badge_requirements.'.$this->requirement_type, [
            'count' => $this->threshold,
        ], $locale);
    }
}
