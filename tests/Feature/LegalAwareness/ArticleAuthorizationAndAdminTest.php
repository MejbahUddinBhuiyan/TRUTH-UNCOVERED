<?php

namespace Tests\Feature\LegalAwareness;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ContributorApproval;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ArticleAuthorizationAndAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_contributors_can_manage_only_their_own_articles_and_revocation_takes_effect_immediately(): void
    {
        $author = User::factory()->create();
        $otherContributor = User::factory()->create();
        $approval = $this->approve($author);
        $this->approve($otherContributor);
        $article = $this->articleFor($author);

        $this->assertTrue(Gate::forUser($author)->allows('update', $article));
        $this->assertFalse(Gate::forUser($author)->allows('delete', $article));
        $this->assertFalse(Gate::forUser($otherContributor)->allows('update', $article));

        $approval->forceFill(['revoked_at' => now()])->save();

        $this->assertFalse($author->isApprovedContributor());
        $this->assertFalse(Gate::forUser($author)->allows('update', $article));
    }

    public function test_admins_can_manage_articles_and_open_all_legal_awareness_admin_pages(): void
    {
        $admin = User::factory()->create()->forceFill(['is_admin' => true]);
        $admin->save();
        $article = $this->articleFor(User::factory()->create());

        $this->assertTrue(Gate::forUser($admin)->allows('update', $article));

        $this->actingAs($admin)
            ->get(route('admin.legal-awareness.articles.index'))
            ->assertOk();
        $this->get(route('admin.legal-awareness.contributors.index'))->assertOk();
        $this->get(route('admin.legal-awareness.categories.index'))->assertOk();
        $this->get(route('admin.legal-awareness.topics.index'))->assertOk();
    }

    public function test_admin_can_approve_and_revoke_a_contributor_without_creating_duplicate_approvals(): void
    {
        $admin = User::factory()->create()->forceFill(['is_admin' => true]);
        $admin->save();
        $contributor = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.legal-awareness.contributors.approve', $contributor), ['reason' => 'Relevant experience'])
            ->assertRedirect();
        $this->post(route('admin.legal-awareness.contributors.approve', $contributor))->assertRedirect();

        $this->assertSame(1, $contributor->contributorApprovals()->whereNull('revoked_at')->count());
        $this->assertTrue($contributor->isApprovedContributor());

        $this->post(route('admin.legal-awareness.contributors.revoke', $contributor), ['reason' => 'Approval withdrawn'])
            ->assertRedirect();

        $this->assertFalse($contributor->isApprovedContributor());
        $this->assertNotNull($contributor->contributorApprovals()->latest('id')->value('revoked_at'));
    }

    public function test_admin_can_manage_taxonomies_but_cannot_delete_items_in_use(): void
    {
        $admin = User::factory()->create()->forceFill(['is_admin' => true]);
        $admin->save();
        $this->actingAs($admin);

        $this->post(route('admin.legal-awareness.categories.store'), [
            'slug' => 'court-process',
            'name_en' => 'Court Process',
            'name_bn' => 'আদালত প্রক্রিয়া',
        ])->assertRedirect();
        $category = ArticleCategory::query()->where('slug', 'court-process')->firstOrFail();
        $this->put(route('admin.legal-awareness.categories.update', $category), [
            'slug' => 'court-process-updated',
            'name_en' => 'Court Process Updated',
            'name_bn' => 'আদালত প্রক্রিয়া হালনাগাদ',
        ])->assertRedirect();
        $category->refresh();
        $this->delete(route('admin.legal-awareness.categories.destroy', $category))->assertRedirect();
        $this->assertDatabaseMissing('article_categories', ['id' => $category->id]);

        $this->post(route('admin.legal-awareness.topics.store'), [
            'slug' => 'case-documents',
            'name_en' => 'Case Documents',
            'name_bn' => 'মামলার নথি',
        ])->assertRedirect();
        $topic = Topic::query()->where('slug', 'case-documents')->firstOrFail();
        $article = $this->articleFor(User::factory()->create());
        $category = ArticleCategory::query()->where('slug', 'legal-rights')->firstOrFail();
        $this->delete(route('admin.legal-awareness.categories.destroy', $category))
            ->assertSessionHasErrors('category');
        $this->assertDatabaseHas('article_categories', ['id' => $category->id]);
        $article->topics()->attach($topic);

        $this->delete(route('admin.legal-awareness.topics.destroy', $topic))
            ->assertSessionHasErrors('topic');
        $this->assertDatabaseHas('topics', ['id' => $topic->id]);

        $unusedTopic = Topic::query()->create([
            'slug' => 'unused-topic',
            'name_en' => 'Unused Topic',
            'name_bn' => 'অব্যবহৃত বিষয়',
        ]);
        $this->delete(route('admin.legal-awareness.topics.destroy', $unusedTopic))->assertRedirect();
        $this->assertDatabaseMissing('topics', ['id' => $unusedTopic->id]);
    }

    private function approve(User $user): ContributorApproval
    {
        return ContributorApproval::query()->create([
            'user_id' => $user->getKey(),
            'approved_by' => User::factory()->create()->getKey(),
            'approved_at' => now(),
        ]);
    }

    private function articleFor(User $author): Article
    {
        return Article::query()->create([
            'article_category_id' => ArticleCategory::query()->where('slug', 'legal-rights')->value('id'),
            'author_id' => $author->getKey(),
            'slug' => 'article-'.$author->getKey(),
            'title_en' => 'A legal awareness article',
            'body_en' => 'Article body.',
        ]);
    }
}
