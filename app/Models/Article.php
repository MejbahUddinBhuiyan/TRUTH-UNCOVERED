<?php

namespace App\Models;

use App\Contracts\EligibleContributionContract;
use App\Enums\CivicContributionType;
use App\Services\CivicRewards\EligibleContribution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Article extends Model implements EligibleContributionContract
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const UNPUBLISHED = 'unpublished';

    public const ARCHIVED = 'archived';

    public const STATUSES = [self::DRAFT, self::PUBLISHED, self::UNPUBLISHED, self::ARCHIVED];

    protected $fillable = [
        'article_category_id',
        'author_id',
        'submission_key',
        'slug',
        'status',
        'title_en',
        'title_bn',
        'excerpt_en',
        'excerpt_bn',
        'body_en',
        'body_bn',
        'sources_en',
        'sources_bn',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'sources_en' => 'array',
            'sources_bn' => 'array',
            'published_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'article_category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'article_topic')->withTimestamps();
    }

    public function notificationDeliveries(): HasMany
    {
        return $this->hasMany(ArticleNotificationDelivery::class);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('articles.status', self::PUBLISHED)
            ->whereNotNull('articles.published_at')
            ->where('articles.published_at', '<=', now());
    }

    public function localized(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $value = $this->getAttribute($field.'_'.$locale);

        return filled($value) ? $value : $this->getAttribute($field.'_en');
    }

    public function civicContributionReference(): string
    {
        return 'article:'.$this->getKey();
    }

    public function toEligibleContribution(): EligibleContribution
    {
        return new EligibleContribution(
            userId: (int) ($this->author_id ?? 0),
            type: CivicContributionType::ApprovedArticle,
            reference: $this->civicContributionReference(),
            isApproved: $this->status === self::PUBLISHED && $this->published_at !== null,
            approvedByAdminId: null,
            reason: 'Approved & published legal awareness article (+25 pts).',
        );
    }
}
