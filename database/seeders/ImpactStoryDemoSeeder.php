<?php

namespace Database\Seeders;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\ImpactStory;
use App\Models\Report;
use App\Models\User;
use App\Services\ImpactStories\CaseOutcomeService;
use App\Services\ImpactStories\ImpactStoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * FICTIONAL Impact Stories demo data (13 stories in every lifecycle state).
 * Run ONLY against a separate demo/test database:
 *
 *   php artisan db:seed --class=ImpactStoryDemoSeeder
 *
 * Every story goes through the real services (independent outcome
 * verification and independent review), so the data is consistent.
 * Never runs in production; safe to run twice.
 */
class ImpactStoryDemoSeeder extends Seeder
{
    public const AUTHOR = ['Demo Story Author (Fictional)', 'story-author@example.test'];

    public const REVIEWER = ['Demo Story Reviewer (Fictional)', 'story-reviewer@example.test'];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('ImpactStoryDemoSeeder refuses to run in production.');

            return;
        }
        config(['services.brevo.enabled' => false]);

        $author = $this->admin(...self::AUTHOR);
        $reviewer = $this->admin(...self::REVIEWER);
        $citizen = User::query()->firstOrCreate(['email' => 'story-citizen@example.test'], ['name' => 'Demo Story Citizen (Fictional)', 'password' => Hash::make('password')]);

        $outcomes = app(CaseOutcomeService::class);
        $stories = app(ImpactStoryService::class);

        foreach ($this->stories() as $index => $row) {
            $reference = 'TU-REP-2026-92'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
            if (Report::withTrashed()->where('reference', $reference)->exists()) {
                continue;
            }

            $report = new Report([
                'title' => 'FICTIONAL: '.$row['en'][0],
                'category' => $row['category']->value,
                'description' => 'FICTIONAL DEMO CASE for Impact Stories. Imaginary situation; no real person or organization.',
                'incident_date' => now()->subMonths(3)->toDateString(),
                'incident_time' => '09:00',
                'division' => $row['division'],
                'district' => $row['division'],
                'upazila_or_location' => 'Fictional area',
                'institution_name' => 'Example Local Office (Fictional)',
                'identity_preference' => IdentityDisplayMode::Anonymous->value,
            ]);
            $report->forceFill(['user_id' => $citizen->id, 'status' => $row['case_status'], 'reference' => $reference, 'submitted_at' => now()->subMonths(3)])->save();
            $report->statusHistories()->create(['changed_by' => $reviewer->id, 'from_status' => ReportStatus::Verified, 'to_status' => $row['case_status'], 'note' => 'Fictional demo case progressed for Impact Stories.', 'created_at' => now()->subMonth()]);

            $outcome = $outcomes->record($report, $author, [
                'outcome_type' => $row['outcome_type'],
                'outcome_date' => now()->subDays(20 + $index)->toDateString(),
                'internal_explanation' => 'Fictional internal note: confirmation recorded in demo files.',
                'supporting_reference' => 'DEMO-RECORD-'.($index + 1),
                'public_summary_en' => $row['en'][3],
                'public_summary_bn' => $row['bn'][3],
            ], null);
            $outcomes->verify($outcome, $reviewer, true, 'Fictional verification for demo.', $outcome->version);

            $story = $stories->create($report->fresh(), $author, [
                'category' => $row['category']->value,
                'location_en' => $row['division'].' (fictional)', 'location_bn' => $row['division_bn'].' (কাল্পনিক)',
                'outcome_date' => now()->subDays(20 + $index)->toDateString(),
                'title_en' => $row['en'][0], 'summary_en' => $row['en'][1], 'challenge_en' => $row['en'][2],
                'action_en' => 'A responsible (fictional) authority reviewed the verified report and scheduled corrective work.',
                'outcome_en' => $row['en'][3], 'impact_en' => 'Residents (fictional) report that the improvement made daily life safer and easier.',
                'title_bn' => $row['bn'][0], 'summary_bn' => $row['bn'][1], 'challenge_bn' => $row['bn'][2],
                'action_bn' => 'একটি দায়িত্বপ্রাপ্ত (কাল্পনিক) কর্তৃপক্ষ যাচাইকৃত রিপোর্টটি পর্যালোচনা করে সংশোধনমূলক কাজের ব্যবস্থা নেয়।',
                'outcome_bn' => $row['bn'][3], 'impact_bn' => 'এলাকাবাসী (কাল্পনিক) জানান, এই উন্নতিতে দৈনন্দিন জীবন আরও নিরাপদ ও সহজ হয়েছে।',
                'privacy_checklist' => array_fill_keys(ImpactStory::CHECKLIST, true),
            ]);

            $target = $row['state'];
            if ($target === ImpactStory::DRAFT) {
                continue;
            }
            $story = $stories->submit($story, $author, $story->version);
            if ($target === ImpactStory::PENDING_REVIEW) {
                continue;
            }
            $decision = in_array($target, [ImpactStory::REJECTED, ImpactStory::CHANGES_REQUESTED], true) ? $target : ImpactStory::APPROVED;
            $story = $stories->review($story, $reviewer, $decision, $decision === ImpactStory::APPROVED ? null : 'Fictional review comment: please clarify the outcome wording.', $story->version, true);
            if (in_array($target, [ImpactStory::APPROVED, ImpactStory::REJECTED, ImpactStory::CHANGES_REQUESTED], true)) {
                continue;
            }
            $story = $stories->publish($story, $reviewer, $story->version);
            if ($target === ImpactStory::ARCHIVED) {
                $stories->archive($story, $reviewer, 'Fictional: archived to demonstrate the archive state.', $story->version);
            }
        }

        $this->command?->info('Fictional impact stories ready. Author: '.self::AUTHOR[1].' / Reviewer: '.self::REVIEWER[1].' / password: password');
    }

    private function admin(string $name, string $email): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make('password')]);
        $user->forceFill(['is_admin' => true, 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        return $user;
    }

    /** @return list<array<string, mixed>> */
    private function stories(): array
    {
        $s = fn ($state, $category, $division, $divisionBn, $type, $caseStatus, array $en, array $bn) => compact('state', 'category', 'division', 'type', 'en', 'bn') + ['division_bn' => $divisionBn, 'outcome_type' => $type, 'case_status' => $caseStatus];
        $closed = ReportStatus::Closed;
        $action = ReportStatus::ActionTaken;

        return [
            $s('published', ReportCategory::Hazard, 'Dhaka', 'ঢাকা', 'corrective_action_completed', $closed,
                ['Damaged public walkway repaired', 'A broken walkway near a fictional market was fully repaired.', 'Pedestrians had to step into traffic because a walkway was broken.', 'The walkway was rebuilt and reopened for pedestrians.'],
                ['ক্ষতিগ্রস্ত ফুটপাত মেরামত', 'একটি কাল্পনিক বাজারের পাশের ভাঙা ফুটপাত পুরোপুরি মেরামত করা হয়েছে।', 'ফুটপাত ভাঙা থাকায় পথচারীদের রাস্তায় নামতে হতো।', 'ফুটপাতটি নতুন করে তৈরি করে পথচারীদের জন্য খুলে দেওয়া হয়েছে।']),
            $s('published', ReportCategory::Bribery, 'Chattogram', 'চট্টগ্রাম', 'process_improved', $closed,
                ['Public service queue made transparent', 'A fictional office introduced a numbered queue and posted official fees.', 'Visitors said they were asked for unofficial payments to skip a line.', 'A numbered token system and an official fee board were introduced.'],
                ['সেবা গ্রহণের লাইন স্বচ্ছ হলো', 'একটি কাল্পনিক অফিসে নম্বরযুক্ত লাইন চালু ও সরকারি ফি টাঙানো হয়েছে।', 'লাইন এড়াতে অনানুষ্ঠানিক অর্থ চাওয়া হচ্ছিল বলে জানা যায়।', 'নম্বরযুক্ত টোকেন ব্যবস্থা ও সরকারি ফি বোর্ড চালু করা হয়েছে।']),
            $s('published', ReportCategory::Hazard, 'Rajshahi', 'রাজশাহী', 'safety_issue_addressed', $action,
                ['Dangerous obstruction removed from a road', 'A fallen structure blocking a fictional road was removed.', 'A collapsed structure partly blocked a busy road at night.', 'The obstruction was removed and warning signs were installed.'],
                ['রাস্তা থেকে বিপজ্জনক বাধা সরানো হলো', 'একটি কাল্পনিক রাস্তা আটকে থাকা ভাঙা কাঠামো সরানো হয়েছে।', 'রাতে একটি ব্যস্ত রাস্তার অংশ ভাঙা কাঠামোয় আটকে ছিল।', 'বাধা সরিয়ে সতর্কতা চিহ্ন বসানো হয়েছে।']),
            $s('published', ReportCategory::Other, 'Khulna', 'খুলনা', 'service_restored', $closed,
                ['Community water supply restored', 'A fictional neighbourhood tap is working again.', 'A shared water point had been dry for several weeks.', 'The water line was repaired and supply was restored.'],
                ['এলাকার পানি সরবরাহ আবার চালু', 'একটি কাল্পনিক পাড়ার কল আবার চালু হয়েছে।', 'একটি সাধারণ পানির কল কয়েক সপ্তাহ ধরে শুকনো ছিল।', 'পানির লাইন মেরামত করে সরবরাহ আবার চালু করা হয়েছে।']),
            $s('published', ReportCategory::Corruption, 'Sylhet', 'সিলেট', 'complaint_resolved', $closed,
                ['Improper service charge corrected', 'A fictional office stopped an extra charge not in its official list.', 'Service users were charged an extra fee that was not on the official list.', 'The extra charge was stopped and the official fee list was displayed.'],
                ['অনুচিত সেবা চার্জ সংশোধন', 'একটি কাল্পনিক অফিস সরকারি তালিকার বাইরের অতিরিক্ত চার্জ বন্ধ করেছে।', 'সেবাগ্রহীতাদের কাছ থেকে সরকারি তালিকার বাইরে অতিরিক্ত ফি নেওয়া হচ্ছিল।', 'অতিরিক্ত চার্জ বন্ধ করে সরকারি ফি তালিকা টাঙানো হয়েছে।']),
            $s('published', ReportCategory::Hazard, 'Barishal', 'বরিশাল', 'corrective_action_completed', $action,
                ['Public lighting improved on a dark street', 'Broken streetlights on a fictional street were replaced.', 'A long stretch of street stayed dark after sunset.', 'Faulty lights were replaced and the street is lit again.'],
                ['অন্ধকার রাস্তায় আলো ফিরল', 'একটি কাল্পনিক রাস্তার নষ্ট বাতি বদলানো হয়েছে।', 'সন্ধ্যার পর রাস্তার বড় একটি অংশ অন্ধকার থাকত।', 'নষ্ট বাতি বদলে রাস্তায় আবার আলো জ্বলছে।']),
            $s('published', ReportCategory::Other, 'Rangpur', 'রংপুর', 'administrative_action_taken', $closed,
                ['Fictional service complaint resolved', 'A long-delayed application at a fictional office was processed.', 'An application stayed unprocessed for months without explanation.', 'The office processed the application and set a clear service timeline.'],
                ['কাল্পনিক সেবা অভিযোগের সমাধান', 'একটি কাল্পনিক অফিসে দীর্ঘদিন আটকে থাকা আবেদন নিষ্পত্তি হয়েছে।', 'একটি আবেদন কোনো ব্যাখ্যা ছাড়াই মাসের পর মাস আটকে ছিল।', 'অফিস আবেদনটি নিষ্পত্তি করে স্পষ্ট সেবা-সময়সীমা নির্ধারণ করেছে।']),
            $s('draft', ReportCategory::Hazard, 'Mymensingh', 'ময়মনসিংহ', 'safety_issue_addressed', $action,
                ['Open manhole covered (draft)', 'An open manhole on a fictional lane was covered.', 'An uncovered manhole was a risk for children.', 'A new cover was installed.'],
                ['খোলা ম্যানহোল ঢাকা হলো (খসড়া)', 'একটি কাল্পনিক গলির খোলা ম্যানহোল ঢাকা হয়েছে।', 'খোলা ম্যানহোলটি শিশুদের জন্য ঝুঁকিপূর্ণ ছিল।', 'নতুন ঢাকনা বসানো হয়েছে।']),
            $s('pending_review', ReportCategory::Bribery, 'Dhaka', 'ঢাকা', 'process_improved', $closed,
                ['Permit counter adopts online tracking (pending)', 'A fictional permit counter now offers online status tracking.', 'Applicants could not check progress without visiting in person.', 'Online status tracking was introduced.'],
                ['পারমিট কাউন্টারে অনলাইন ট্র্যাকিং (অপেক্ষমাণ)', 'একটি কাল্পনিক পারমিট কাউন্টারে এখন অনলাইনে অবস্থা দেখা যায়।', 'সরাসরি না গিয়ে আবেদনের অগ্রগতি জানা যেত না।', 'অনলাইনে অবস্থা দেখার ব্যবস্থা চালু হয়েছে।']),
            $s('changes_requested', ReportCategory::Other, 'Khulna', 'খুলনা', 'service_restored', $action,
                ['School drinking water restored (changes requested)', 'A fictional school has drinking water again.', 'Students had no safe drinking water for weeks.', 'The filter was replaced.'],
                ['স্কুলে খাবার পানি ফিরল (সংশোধন চাওয়া)', 'একটি কাল্পনিক স্কুলে আবার খাবার পানি পাওয়া যাচ্ছে।', 'কয়েক সপ্তাহ শিক্ষার্থীদের নিরাপদ খাবার পানি ছিল না।', 'ফিল্টার বদলানো হয়েছে।']),
            $s('approved', ReportCategory::Hazard, 'Chattogram', 'চট্টগ্রাম', 'corrective_action_completed', $closed,
                ['Bus stop shelter repaired (approved)', 'A damaged fictional bus shelter was repaired.', 'Commuters waited in the rain under a broken roof.', 'The shelter roof was repaired.'],
                ['বাস স্টপের ছাউনি মেরামত (অনুমোদিত)', 'একটি কাল্পনিক ক্ষতিগ্রস্ত বাস ছাউনি মেরামত হয়েছে।', 'ভাঙা ছাদের নিচে যাত্রীরা বৃষ্টিতে ভিজতেন।', 'ছাউনির ছাদ মেরামত করা হয়েছে।']),
            $s('rejected', ReportCategory::Corruption, 'Sylhet', 'সিলেট', 'other', $closed,
                ['Unclear market fee story (rejected)', 'A fictional story whose outcome wording was not supported.', 'Market vendors raised concerns about fees.', 'The office reviewed its fee list.'],
                ['অস্পষ্ট বাজার ফি গল্প (প্রত্যাখ্যাত)', 'একটি কাল্পনিক গল্প যার ফলাফলের ভাষা সমর্থিত ছিল না।', 'বাজারের বিক্রেতারা ফি নিয়ে উদ্বেগ জানান।', 'অফিস তাদের ফি তালিকা পর্যালোচনা করেছে।']),
            $s('archived', ReportCategory::Hazard, 'Rajshahi', 'রাজশাহী', 'safety_issue_addressed', $closed,
                ['Riverbank railing installed (archived)', 'A fictional riverside walkway got a safety railing.', 'A riverside path had no railing.', 'A safety railing was installed.'],
                ['নদীর পাড়ে রেলিং স্থাপন (আর্কাইভ)', 'একটি কাল্পনিক নদীর পাড়ের পথে নিরাপত্তা রেলিং বসেছে।', 'নদীর পাড়ের পথে কোনো রেলিং ছিল না।', 'নিরাপত্তা রেলিং বসানো হয়েছে।']),
        ];
    }
}
