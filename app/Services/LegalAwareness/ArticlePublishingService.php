<?php

namespace App\Services\LegalAwareness;

use App\Jobs\SendArticlePublishedNotifications;
use App\Models\Article;
use App\Models\Topic;
use App\Models\User;
use App\Services\CivicRewards\CivicPointService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArticlePublishingService
{
    public function __construct(
        private readonly ?CivicPointService $civicPoints = null,
    ) {}

    public function create(User $actor, array $data): Article
    {
        return DB::transaction(function () use ($actor, $data): Article {
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            Gate::forUser($lockedActor)->authorize('create', Article::class);

            $article = Article::query()->firstOrCreate(
                [
                    'author_id' => $lockedActor->getKey(),
                    'submission_key' => $data['submission_key'],
                ],
                $this->contentAttributes($data) + [
                    'status' => $data['intent'] === 'publish' ? Article::PUBLISHED : Article::DRAFT,
                    'published_at' => $data['intent'] === 'publish' ? now() : null,
                ]
            );

            if ($article->wasRecentlyCreated) {
                $article->topics()->sync($data['topics'] ?? []);

                if ($article->status === Article::PUBLISHED) {
                    $this->notifyFollowersAfterCommit($article);
                    $this->points()->awardPublishedArticle($article, $lockedActor);
                }
            }

            return $article;
        });
    }

    public function update(User $actor, Article $article, array $data): Article
    {
        return DB::transaction(function () use ($actor, $article, $data): Article {
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            $lockedArticle = Article::query()->lockForUpdate()->findOrFail($article->getKey());
            Gate::forUser($lockedActor)->authorize('update', $lockedArticle);
            $this->assertVersion($lockedArticle, (int) $data['version']);

            $lockedArticle->fill($this->contentAttributes($data, (int) $lockedArticle->getKey()));
            // Preview an existing article in memory. Keep its public version and topics intact.
            if ($data['intent'] === 'preview') {
                $lockedArticle->setRelation('topics', Topic::query()->whereIn('id', $data['topics'] ?? [])->get());

                return $lockedArticle;
            }

            $firstPublication = $data['intent'] === 'publish' && $lockedArticle->published_at === null;
            if ($data['intent'] === 'publish') {
                $lockedArticle->status = Article::PUBLISHED;
            } elseif ($data['intent'] === 'draft') {
                $lockedArticle->status = Article::DRAFT;
            }
            if ($data['intent'] === 'publish' && $lockedArticle->published_at === null) {
                $lockedArticle->published_at = now();
            }
            $lockedArticle->forceFill(['version' => $lockedArticle->version + 1])->save();
            $lockedArticle->topics()->sync($data['topics'] ?? []);

            if ($firstPublication) {
                $this->notifyFollowersAfterCommit($lockedArticle);
            }

            if ($lockedArticle->status === Article::PUBLISHED) {
                $this->points()->awardPublishedArticle($lockedArticle, $lockedActor);
            } elseif ($lockedArticle->status === Article::DRAFT) {
                $this->points()->revokePublishedArticle(
                    article: $lockedArticle,
                    actingAdmin: $lockedActor,
                    reason: 'Published educational article returned to draft status.',
                    blockReapproval: false,
                );
            }

            return $lockedArticle;
        });
    }

    public function transition(User $actor, Article $article, string $action, int $version): Article
    {
        return DB::transaction(function () use ($actor, $article, $action, $version): Article {
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            $lockedArticle = Article::query()->lockForUpdate()->findOrFail($article->getKey());
            Gate::forUser($lockedActor)->authorize($action, $lockedArticle);
            $this->assertVersion($lockedArticle, $version);

            if ($action === 'unpublish' && $lockedArticle->status !== Article::PUBLISHED) {
                throw ValidationException::withMessages([
                    'status' => __('legal.validation.unpublish_only_published'),
                ]);
            }
            if ($action === 'archive' && $lockedArticle->status === Article::ARCHIVED) {
                throw ValidationException::withMessages([
                    'status' => __('legal.validation.already_archived'),
                ]);
            }

            $firstPublication = $action === 'publish' && $lockedArticle->published_at === null;
            if ($action === 'publish') {
                $lockedArticle->status = Article::PUBLISHED;
                $lockedArticle->published_at ??= now();
            } elseif ($action === 'unpublish') {
                $lockedArticle->status = Article::UNPUBLISHED;
            } else {
                $lockedArticle->status = Article::ARCHIVED;
            }
            $lockedArticle->forceFill(['version' => $lockedArticle->version + 1])->save();

            if ($firstPublication) {
                $this->notifyFollowersAfterCommit($lockedArticle);
            }

            if ($action === 'publish') {
                $this->points()->awardPublishedArticle($lockedArticle, $lockedActor);
            } elseif (in_array($action, ['unpublish', 'archive'], true)) {
                $this->points()->revokePublishedArticle(
                    article: $lockedArticle,
                    actingAdmin: $lockedActor,
                    reason: "Published educational article transitioned to {$action} status.",
                    blockReapproval: false,
                );
            }

            return $lockedArticle;
        });
    }

    private function points(): CivicPointService
    {
        return $this->civicPoints ?? app(CivicPointService::class);
    }

    private function notifyFollowersAfterCommit(Article $article): void
    {
        $articleId = (int) $article->getKey();

        DB::afterCommit(static fn () => SendArticlePublishedNotifications::dispatch($articleId));
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function contentAttributes(array $data, ?int $ignoreId = null): array
    {
        $attributes = Arr::only($data, [
            'article_category_id',
            'title_en',
            'title_bn',
            'excerpt_en',
            'excerpt_bn',
            'body_en',
            'body_bn',
        ]);
        $attributes['slug'] = $this->uniqueSlug($data['slug'] ?? null, $data['title_en'], $ignoreId);
        $attributes['sources_en'] = $this->normalizedSources($data['sources_en'] ?? []);
        $attributes['sources_bn'] = $this->normalizedSources($data['sources_bn'] ?? []);

        return $attributes;
    }

    /** @param array<int, array{label?: string|null, url?: string|null}> $sources
     * @return array<int, array{label: string, url: string}>
     */
    private function normalizedSources(array $sources): array
    {
        return collect($sources)
            ->filter(fn (array $source): bool => filled($source['label'] ?? null) && filled($source['url'] ?? null))
            ->map(fn (array $source): array => [
                'label' => trim($source['label']),
                'url' => trim($source['url']),
            ])
            ->values()
            ->all();
    }

    private function uniqueSlug(?string $slug, string $title, ?int $ignoreId = null): string
    {
        $base = Str::lower(trim($slug ?: $title));
        $base = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $base) ?? '';
        $base = trim($base, '-');
        $base = $base !== '' ? $base : 'legal-article';
        $base = Str::limit($base, 175, '');
        // The topic directory owns /know-your-rights/topics.
        $candidate = $base === 'topics' ? 'topics-article' : $base;
        while (Article::query()->where('slug', $candidate)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '<>', $ignoreId))
            ->exists()) {
            $candidate = Str::limit($base, 175, '').'-'.Str::lower(Str::random(8));
        }

        return $candidate;
    }

    private function assertVersion(Article $article, int $submittedVersion): void
    {
        if ($article->version !== $submittedVersion) {
            throw ValidationException::withMessages([
                'version' => __('legal.validation.stale_edit'),
            ]);
        }
    }
}
