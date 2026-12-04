# Evidence Vault সেটআপ (বাংলা, ধাপে ধাপে)

এই zip-এ Milestone 3 থেকে 8-এর সব কাজ আছে: এনক্রিপশন, API, বাংলা/ইংরেজি পেজ, টেস্ট, Postman, ডকুমেন্টেশন, ভিডিও আপলোড আর ওয়াটারমার্ক।

> **গুরুত্বপূর্ণ:** এখন `main`-এ Sarika-র আসল `reports` টেবিল আছে। তাই এই কাজ আর আগের Milestone 2-এর dev-only Report stub ব্যবহার করে না। নতুন ব্রাঞ্চটা `origin/main` থেকে বানাতে হবে। আপনার পুরনো ব্রাঞ্চ যেমন আছে তেমনই থাকবে, কিছুই মুছবে না।

সব কমান্ড VS Code-এর টার্মিনালে চালাবেন (`Ctrl + ``), ফোল্ডার `C:\dev\TRUTH-UNCOVERED`।

## ১. পুরনো কাজ নিরাপদে রাখুন

```powershell
cd C:\dev\TRUTH-UNCOVERED
git status
```

কিছু uncommitted থাকলে:

```powershell
git add -A
git commit -m "chore: save milestone 2 work"
```

## ২. `main` থেকে নতুন ব্রাঞ্চ

```powershell
git fetch origin
git log -1 --oneline origin/main
git switch -c feature/evidence-vault origin/main
git branch --show-current
```

শেষ লাইনে `feature/evidence-vault` দেখাবে। `git log` লাইনটি `8a85419`-এ শুরু না হলে zip বসানোর আগে জানাবেন।

## ৩. zip বসান

zip-টা `Downloads` ফোল্ডারে রাখুন, তারপর:

```powershell
Expand-Archive "$HOME\Downloads\truth-uncovered-evidence-vault.zip" -DestinationPath C:\dev\TRUTH-UNCOVERED -Force
git status --short
git diff --stat
```

`git diff --stat`-এ ঠিক এই ৫টা ফাইল থাকবে: `.env.example`, `bootstrap/providers.php`, `resources/views/reports/show.blade.php`, `routes/api.php`, `routes/web.php` (মোট প্রায় 16 লাইন যোগ, 2 লাইন বাদ)। বাকি সব নতুন ফাইল (`??`)।

## ৪. php.ini-তে আপলোডের সীমা বাড়ান (ভিডিওর জন্য)

```powershell
Start-Process notepad "C:\xampp\php\php.ini" -Verb RunAs
```

এই লাইনগুলো খুঁজে মান বদলান:

```
upload_max_filesize=120M
post_max_size=128M
```

Save করে টার্মিনাল বন্ধ করে নতুন টার্মিনাল খুলুন। যাচাই: `php -i | Select-String "upload_max_filesize|post_max_size"`

## ৫. নতুন ডাটাবেস (পুরনোটায় stub reports টেবিল আছে)

XAMPP-এ MySQL Start করুন, তারপর:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS truth_uncovered_vault_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

`.env` খুলে শুধু এই লাইন বদলান:

```
DB_DATABASE=truth_uncovered_vault_dev
```

## ৬. ইনস্টল, কী, মাইগ্রেশন, ডেমো ডাটা

```powershell
composer install
npm install
php artisan evidence:key
php artisan config:clear
php artisan db:show
php artisan migrate
php artisan db:seed --class=ReportDemoSeeder
php artisan db:seed --class=EvidenceDemoSeeder
php artisan evidence:verify
npm run build
```

- `db:show`-এ `truth_uncovered_vault_dev` দেখাতে হবে।
- `evidence:verify` শেষে `Checked: 4, failed: 0`।
- `.env`-এ এখন `EVIDENCE_MASTER_KEY=base64:...` আছে। এটা কোথাও নিরাপদে ব্যাকআপ রাখুন, কাউকে দেবেন না।

## ৭. টেস্ট

```powershell
vendor\bin\pint --test
php artisan test --filter=Evidence
php artisan test
```

প্রত্যাশিত: Evidence টেস্ট 54 passed, পুরো স্যুট 211 passed।

## ৮. ব্রাউজারে দেখুন

```powershell
php artisan serve --port=1350
```

http://127.0.0.1:1350 → লগইন `citizen-demo@example.test` / `password` → My Reports → একটি draft রিপোর্ট খুলুন → **Open Evidence Vault**। বাকিটা `docs/evidence/DEMO_CHECKLIST.md`-এ।

## ৯. Postman

`docs/evidence/POSTMAN_GUIDE.md` দেখুন। টোকেন: `php artisan report:token citizen-demo@example.test`

## ১০. Commit ও Push

```powershell
git status
git add -A
git status
git commit -m "feat(evidence): encrypted evidence vault with watermarking, API, bilingual UI, tests and docs"
git push -u origin feature/evidence-vault
```

`git status`-এ `.env` বা `storage/app/private/vault` দেখা গেলে commit করবেন না, আগে জানাবেন।
