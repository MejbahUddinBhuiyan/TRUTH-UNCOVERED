# কমিউনিটি ট্রাস্ট স্কোর — চালানোর নির্দেশিকা ও Viva গাইড

Maksuratun Nessa · 22301367 · Module 3, Member-3 · পোর্ট **1367**

---

## অংশ ১: zip বসানো

**১. আগে নিশ্চিত হোন আপনি ঠিক branch এ আছেন।** VS Code Terminal এ দিন:

```powershell
cd C:\Users\Asus\TRUTH-UNCOVERED
git branch --show-current
git log -1 --oneline
```

প্রথম কমান্ডে `feature/community-trust-score` আর দ্বিতীয়টায় `db76e60 feat: add bilingual dashboard navigation...` আসা উচিত।
অন্য কোনো commit দেখালে zip extract করার আগে থামুন, আর জানান। মানে গ্রুপের কেউ নতুন কিছু push করেছে।

**২. zip টা extract করুন।**
`truth-uncovered-trust-score.zip` এ ডান-ক্লিক করুন → **Extract All…** → গন্তব্য হিসেবে দিন `C:\Users\Asus\TRUTH-UNCOVERED` → **Extract**।
"Replace or Skip Files" জিজ্ঞেস করলে **Replace the files in the destination** বেছে নিন। ৬টা ফাইল replace হবে, আর বাকিগুলো সব নতুন ফাইল।

**৩. চেক করুন:**

```powershell
git status --short
```

উপরে ৬টা `M` (modified) ফাইল আর অনেকগুলো `??` (নতুন) ফাইল দেখাবে। এটাই ঠিক।

---

## অংশ ২: চালানো (একটা একটা করে কমান্ড দিন)

> XAMPP Control Panel এ **MySQL** চালু (Start) আছে কি না আগে দেখে নিন।

**১. যেগুলো এখনো বাকি আছে:**

```powershell
php artisan key:generate
npm install
```

**২. ডাটাবেস তৈরি:**

```powershell
& "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS truth_uncovered_trust_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

**৩. `.env` ফাইল খুলে এই লাইনগুলো বদলান (Ctrl+S দিয়ে সেভ করবেন):**

```dotenv
APP_URL=http://127.0.0.1:1367

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=truth_uncovered_trust_dev
DB_USERNAME=root
DB_PASSWORD=
```

`.env` এ যদি `DB_CONNECTION=sqlite` থাকে, তাহলে এটা `mysql` করে দিন। নিচের `DB_` লাইনগুলোর শুরুতে `#` থাকলে সেটাও মুছে দিন।

**৪. টেবিল তৈরি আর demo data:**

```powershell
php artisan config:clear
php artisan migrate
php artisan db:seed --class=TrustDemoSeeder
```

`migrate:fresh` **কখনো চালাবেন না।** ওটা সব টেবিল মুছে দেয়।

**৫. টেস্ট:**

```powershell
php artisan test
```

শেষে দেখাবে `Tests: 140 passed`।

**৬. CSS build আর সার্ভার চালু:**

```powershell
npm run build
php artisan serve --port=1367
```

সার্ভার চলা অবস্থায় Terminal বন্ধ করবেন না। নতুন কমান্ড দিতে হলে Terminal প্যানেলের **+** দিয়ে আরেকটা Terminal খুলে নিন।

---

## অংশ ৩: ব্রাউজারে দেখা

| পেজ | ঠিকানা |
|---|---|
| ড্যাশবোর্ড (চার্টসহ) | http://127.0.0.1:1367/trust |
| প্রতিষ্ঠানের তালিকা, সার্চ, ফিল্টার | http://127.0.0.1:1367/trust/institutions |
| একটা প্রোফাইল (স্কোর আছে) | তালিকায় **Riverbend Upazila Land Office** → View profile |
| "Insufficient Data" উদাহরণ | **Lakeside Municipal Service Desk** |
| সূত্র ও হাতে-কলমে উদাহরণ | http://127.0.0.1:1367/trust/methodology |
| তুলনা | http://127.0.0.1:1367/trust/compare |
| অ্যাডমিন (লগইন লাগবে) | http://127.0.0.1:1367/admin/trust |

**অ্যাডমিন লগইন (শুধু লোকাল ডেমোর জন্য):** `trust-admin@example.test` / `password`

উপরের EN / বাংলা বাটনে চাপলে পুরো পেজ বাংলায় চলে যাবে। জেলার নাম আর সংখ্যাও বাংলায় দেখাবে।

**নিজের অ্যাকাউন্টকে অ্যাডমিন বানাতে চাইলে:** আগে সাইটে Sign Up করুন, তারপর এটা দিন:

```powershell
php artisan trust:make-admin আপনার-ইমেইল@example.com
```

---

## অংশ ৪: Postman (VS Code extension)

1. VS Code এর বাম পাশের Postman আইকন → **Import** → `docs/trust/TrustScore.postman_collection.json` বেছে নিন।
2. Token তৈরি করুন (নতুন Terminal এ):

   ```powershell
   php artisan trust:token trust-admin@example.test
   ```

   যে লম্বা লাইনটা আসবে (যেমন `3|ePT4Q...`), সেটা কপি করে collection এর **Variables** ট্যাবে `admin_token` এ বসান।
3. 403 টেস্টের জন্য একটা সাধারণ অ্যাকাউন্ট Sign Up করুন। তারপর `php artisan trust:token সেই-ইমেইল` চালিয়ে token টা `user_token` এ বসান।
4. ১৮টা request আছে। প্রতিটার নামেই প্রত্যাশিত status লেখা আছে (200 / 201 / 401 / 403 / 404 / 422)। এগুলো আমি নিজে চালিয়ে দেখেছি, সবগুলো মিলেছে।

**স্ক্রিনশটে যা থাকা দরকার:** controller কোড (যেমন `app/Http/Controllers/Api/V1/InstitutionController.php`), Postman এর URL + Method + Headers, নিচের status (যেমন `200 OK`), আর JSON response।

---

## অংশ ৫: GitHub এ পাঠানো

```powershell
git add .
git status
git commit -m "feat(trust): add Community Trust Score engine, API, pages, tests and docs"
git push -u origin feature/community-trust-score
```

`git status` এ `.env` ফাইলটা **আসার কথা না**, কারণ ওটা `.gitignore` এ আছে। দেখালে commit করবেন না।
Push করতে Mejbah কে আপনাকে GitHub repo তে collaborator হিসেবে যোগ করতে হবে।

---

## অংশ ৬: Viva তে যা বুঝে যেতে হবে

### সূত্র (`config/trust.php`, version v1.0)

```
OutcomeScore        = (5 × 50 + Σ ফলাফল পয়েন্ট) / (5 + n)
ResponsivenessScore = (5 × 50 + Σ সাড়াদান পয়েন্ট) / (5 + nr)
TrustScore          = 0.8 × OutcomeScore + 0.2 × ResponsivenessScore
```

- **ফলাফল পয়েন্ট:** সমাধান = ১০০, আংশিক = ৬০, সমাধান হয়নি = ২০
- **সাড়াদান পয়েন্ট:** ৭ দিনের মধ্যে = ১০০, ৬০ দিন বা বেশি = ০, মাঝে সরলরেখায়। যেমন ৩০ দিন → ১০০×(৬০−৩০)/(৬০−৭) = ৫৬.৬০
- **n** = যোগ্য যাচাইকৃত কেস, **nr** = যেসব কেসে সাড়াদানের সময় আছে
- **n < ৫** হলে স্কোর দেখানো হয় না, তার বদলে "Insufficient Data" দেখায়

### "5 × 50" কেন? (Bayesian smoothing)

ধরুন একটা প্রতিষ্ঠানের ১টা কেস, আর সেটা সমাধান হয়েছে। smoothing না থাকলে স্কোর হতো ১০০, যা বিভ্রান্তিকর।
তাই ধরে নিই শুরুতেই ৫টা "কাল্পনিক" কেস আছে, যার প্রতিটার মান ৫০ (নিরপেক্ষ)। তাতে স্কোর হয় (২৫০+১০০)/৬ = ৫৮.৩৩।
যত বেশি আসল কেস আসে, কাল্পনিক ৫টার প্রভাব তত কমে।

### FR এর সাথে মিল

আপনার FR বলে, স্কোর হবে "case responses, completed actions, average response time" দিয়ে:
- **completed actions** → ফলাফলের ধরন (সমাধান / আংশিক / সমাধান হয়নি)
- **case responses + average response time** → সাড়াদান অংশ (`response_days`)
- **"update as case information changes"** → Observer → Event → Listener → স্বয়ংক্রিয় পুনরায় হিসাব

### Demo data এর ফল (হাতে মিলিয়ে দেখানো যায়)

| প্রতিষ্ঠান | কী দেখায় | ফল |
|---|---|---|
| Riverbend Land Office | যথেষ্ট তথ্য | **68.34** (O=68.46, R=67.84, n=8) |
| Greenfield Health Centre | দুর্বল ফলাফল, দেরিতে সাড়া | **47.20** |
| Riverside Union Parishad | ভালো রেকর্ড | **76.21** |
| Lakeside Municipal Desk | মাত্র ৩টা কেস | **Insufficient Data** |
| Hilltop Model School | ৬টা অভিযোগ, কোনোটা যাচাই হয়নি | **No verified data**। শাস্তি পায়নি ✔ |
| Northern Power Billing | ৯টা রেকর্ড, কিন্তু ডুপ্লিকেট আছে | ৫টা কেস ধরা হয়েছে ✔ |
| Coastal Ferry Counter | একটা কেসের ফল বদলেছে | শুধু সর্বশেষ রেকর্ড গণনা ✔ (63.08) |
| Brahmaputra Passport Desk | কিছুই নেই | No verified data |
| Old Town Records Office | inactive | জনসাধারণের পেজে দেখায় না ✔ |

**Riverbend হাতে হিসাব:**
- ৫টা সমাধান + ২টা আংশিক + ১টা সমাধান হয়নি → ৫×১০০ + ২×৬০ + ২০ = ৬৪০
- OutcomeScore = (২৫০ + ৬৪০) / (৫ + ৮) = ৮৯০ / ১৩ = **68.46**
- সাড়াদান: ৪, ৬, ১০, ৩, ২১, ৪৫ দিন → ১০০ + ১০০ + ৯৪.৩৪ + ১০০ + ৭৩.৫৮ + ২৮.৩০ = ৪৯৬.২২
- ResponsivenessScore = (২৫০ + ৪৯৬.২২) / (৫ + ৬) = **67.84**
- TrustScore = ০.৮ × ৬৮.৪৬ + ০.২ × ৬৭.৮৪ = **68.34**

### গুরুত্বপূর্ণ ফাইল কোনটা কী করে

| ফাইল | কাজ |
|---|---|
| `config/trust.php` | সব সংখ্যা (prior, পয়েন্ট, ওজন, ন্যূনতম কেস) আর version |
| `app/Services/Trust/TrustScoreCalculator.php` | শুধু অঙ্ক। ডাটাবেস ছাড়া, তাই একই input দিলে সবসময় একই ফল |
| `app/Services/Trust/TrustScoreRecalculator.php` | ডাটাবেস থেকে কেস আনে, ডুপ্লিকেট বাদ দেয়, একটা transaction এ স্কোর + contributions + audit log লেখে |
| `app/Observers/VerifiedCaseOutcomeObserver.php` | কেস save/delete হলে event পাঠায় |
| `app/Listeners/RecalculateInstitutionTrust.php` | event পেলে পুনরায় হিসাব চালায় |
| `app/Services/Trust/PublicTrustView.php` | জনসাধারণ কোন তথ্য দেখতে পাবে তা ঠিক করে (গোপন তথ্য বাদ) |
| `app/Policies/InstitutionPolicy.php` | শুধু অ্যাডমিন বদলাতে পারে |
| `database/seeders/TrustDemoSeeder.php` | কাল্পনিক demo data |
| `tests/Unit/Trust`, `tests/Feature/Trust` | ৬২টা টেস্ট |

### প্রশ্ন আসতে পারে

- **"অভিযোগ বেশি হলে স্কোর কমে?"** না। শুধু যাচাইকৃত কেস যার চূড়ান্ত ফল আছে, সেগুলো গণনা হয়। Hilltop School এর উদাহরণ দেখান।
- **"একই কেস দুইবার এলে?"** `case_uuid` দিয়ে একবারই ধরা হয়। ডাটাবেসে `(institution_id, case_uuid)` unique constraint আছে। Northern Power এর উদাহরণ দেখান।
- **"দুইবার recalculate করলে?"** ফল একই থাকে (idempotent)। Audit log এ `changed = false` দেখায়।
- **"কোন নীতিতে হিসাব হয়েছে কীভাবে জানব?"** প্রতিটা স্কোর, contribution আর log এ `calculation_version` রাখা আছে। Version আলাদা হলে তুলনায় র‍্যাঙ্ক করা হয় না।
- **"Livewire/ApexCharts কেন নেই?"** গ্রুপের repo তে এগুলো ইনস্টল নেই। শুধু একটা feature এর জন্য পুরো গ্রুপের dependency বদলানো হয়নি। পেজগুলো Blade + Tailwind দিয়ে server-side এ তৈরি। চার্টগুলো CSS bar, তাই কোনো JavaScript লাগে না, আর বাংলা/ইংরেজি দুটোতেই চলে। পরে গ্রুপ Livewire যোগ করলে একই service class ব্যবহার করা যাবে।
