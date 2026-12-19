<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class LegalAwarenessDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Fictional legal-awareness demo content must not be seeded in production.');
        }

        $author = User::query()
            ->where('is_admin', true)
            ->orWhereHas('contributorApprovals', fn ($query) => $query->whereNull('revoked_at'))
            ->first();

        if ($author === null) {
            throw new RuntimeException('Create an admin or approved contributor before running the optional demo seeder.');
        }

        $topics = collect([
            ['fictional-clear-communication', 'Fictional demo: clear communication', 'কাল্পনিক ডেমো: স্পষ্ট যোগাযোগ'],
            ['fictional-record-keeping', 'Fictional demo: organizing notes', 'কাল্পনিক ডেমো: নোট সাজানো'],
            ['fictional-safety-planning', 'Fictional demo: safety planning', 'কাল্পনিক ডেমো: নিরাপত্তা পরিকল্পনা'],
            ['fictional-asking-for-help', 'Fictional demo: asking for help', 'কাল্পনিক ডেমো: সহায়তা চাওয়া'],
        ])->mapWithKeys(function (array $topic): array {
            $model = Topic::query()->firstOrCreate(
                ['slug' => $topic[0]],
                ['name_en' => $topic[1], 'name_bn' => $topic[2]]
            );

            return [$topic[0] => $model];
        });

        $examples = [
            ['fictional-demo-clear-question', 'Fictional demo: drafting a clear question', 'কাল্পনিক ডেমো: স্পষ্ট প্রশ্ন লেখা', 'legal-rights', 'fictional-clear-communication'],
            ['fictional-demo-organized-notes', 'Fictional demo: organizing personal notes', 'কাল্পনিক ডেমো: ব্যক্তিগত নোট সাজানো', 'legal-rights', 'fictional-record-keeping'],
            ['fictional-demo-safe-conversation', 'Fictional demo: planning a conversation safely', 'কাল্পনিক ডেমো: নিরাপদে কথোপকথনের পরিকল্পনা', 'safety-tips', 'fictional-safety-planning'],
            ['fictional-demo-asking-support', 'Fictional demo: preparing to ask for support', 'কাল্পনিক ডেমো: সহায়তা চাইতে প্রস্তুতি', 'reporting-steps', 'fictional-asking-for-help'],
            ['fictional-demo-document-checklist', 'Fictional demo: making a document checklist', 'কাল্পনিক ডেমো: নথির তালিকা তৈরি', 'legal-rights', 'fictional-record-keeping'],
            ['fictional-demo-conversation-notes', 'Fictional demo: keeping conversation notes', 'কাল্পনিক ডেমো: কথোপকথনের নোট রাখা', 'reporting-steps', 'fictional-record-keeping'],
            ['fictional-demo-support-options', 'Fictional demo: mapping support options', 'কাল্পনিক ডেমো: সহায়তার বিকল্প সাজানো', 'safety-tips', 'fictional-asking-for-help'],
            ['fictional-demo-follow-up-question', 'Fictional demo: preparing a follow-up question', 'কাল্পনিক ডেমো: পরবর্তী প্রশ্ন প্রস্তুত', 'reporting-steps', 'fictional-clear-communication'],
            ['fictional-demo-private-notes', 'Fictional demo: storing private notes carefully', 'কাল্পনিক ডেমো: ব্যক্তিগত নোট যত্নে রাখা', 'safety-tips', 'fictional-safety-planning'],
            ['fictional-demo-clear-summary', 'Fictional demo: writing a short summary', 'কাল্পনিক ডেমো: সংক্ষিপ্ত সারাংশ লেখা', 'reporting-steps', 'fictional-clear-communication'],
            ['fictional-demo-helpful-records', 'Fictional demo: arranging helpful records', 'কাল্পনিক ডেমো: প্রয়োজনীয় নথি সাজানো', 'legal-rights', 'fictional-record-keeping'],
            ['fictional-demo-safe-next-steps', 'Fictional demo: considering safe next steps', 'কাল্পনিক ডেমো: নিরাপদ পরবর্তী পদক্ষেপ ভাবা', 'safety-tips', 'fictional-safety-planning'],
        ];

        foreach ($examples as [$slug, $titleEn, $titleBn, $categorySlug, $topicSlug]) {
            $article = Article::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'article_category_id' => ArticleCategory::query()->where('slug', $categorySlug)->firstOrFail()->getKey(),
                    'author_id' => $author->getKey(),
                    'status' => Article::DRAFT,
                    'published_at' => null,
                    'title_en' => $titleEn,
                    'title_bn' => $titleBn,
                    'excerpt_en' => 'Fictional interface sample only; this is not legal guidance.',
                    'excerpt_bn' => 'শুধু কাল্পনিক ইন্টারফেস নমুনা; এটি আইনি নির্দেশনা নয়।',
                    'body_en' => 'Fictional demonstration content for interface testing only. It asserts no legal rights, obligations, procedures, or advice. Replace it with guidance reviewed by a qualified contributor before publication.',
                    'body_bn' => 'শুধু ইন্টারফেস পরীক্ষার জন্য কাল্পনিক নমুনা। এতে কোনো আইনি অধিকার, বাধ্যবাধকতা, পদ্ধতি বা পরামর্শের দাবি করা হয় না। প্রকাশের আগে যোগ্য অনুমোদিত লেখকের পর্যালোচিত তথ্য দিয়ে এটি প্রতিস্থাপন করুন।',
                    'sources_en' => [],
                    'sources_bn' => [],
                ]
            );
            $article->topics()->sync([$topics[$topicSlug]->getKey()]);
        }

        $this->command?->info('Seeded 12 fictional legal-awareness draft articles (not published).');
    }
}
