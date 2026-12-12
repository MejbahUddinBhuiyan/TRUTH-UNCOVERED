# সেটআপ গাইড (বাংলা): Anonymous Reporting + Verified Citizen Badge

এই কাজটা `feature/admin-verification-panel` branch-এর উপর বানানো। admin panel, `admin` middleware আর audit log শুধু ওই branch-এই আছে। **`main`-এ কিছু push করবেন না।**

সব কমান্ড VS Code-এর টার্মিনালে চালাবেন (`Ctrl + ~`)।

## ১. প্রজেক্ট ফোল্ডারে যান

আগে থেকে clone করা থাকলে:

```powershell
cd C:\dev\TRUTH-UNCOVERED
git status
```

`git status`-এ কোনো পরিবর্তন দেখালে আগে commit করে নিন: `git add -A`, তারপর `git commit -m "chore: save work"`।

clone করা না থাকলে:

```powershell
New-Item -ItemType Directory -Path C:\dev -Force
cd C:\dev
git clone https://github.com/MejbahUddinBhuiyan/TRUTH-UNCOVERED.git
cd C:\dev\TRUTH-UNCOVERED
```

## ২. নতুন branch বানান

```powershell
git fetch origin
git log -1 --oneline origin/feature/admin-verification-panel
git switch -c feature/anonymous-reporting-citizen-verification origin/feature/admin-verification-panel
git branch --show-current
```

`git log` লাইনটা `bd957b6` দিয়ে শুরু হওয়ার কথা। শেষ লাইনে দেখাবে `feature/anonymous-reporting-citizen-verification`।

## ৩. zip বসান

```powershell
Expand-Archive "$HOME\Downloads\anonymous-reporting-citizen-verification.zip" -DestinationPath C:\dev\TRUTH-UNCOVERED -Force
git diff --stat
git status --short
```

`git diff --stat`-এ ঠিক ১৭টা ফাইল modified দেখাবে। বাকি সব নতুন ফাইল (`??`)।

## ৪. ইনস্টল ও সেটআপ

```powershell
composer install
npm.cmd install
Copy-Item .env.example .env -ErrorAction SilentlyContinue
php artisan verification:key
php artisan config:clear
php artisan db:show
php artisan migrate
php artisan db:seed --class=CitizenVerificationDemoSeeder
npm.cmd run build
```

`.env` আগে থেকেই থাকলে `Copy-Item` কিছু বদলাবে না।

## ৫. টেস্ট

```powershell
.\vendor\bin\pint.bat --test
php artisan test --filter=CitizenVerification
php artisan test
git diff --check
```

আমার workspace-এ ফলাফল: নতুন টেস্ট 60 passed, পুরো প্রজেক্ট 435 passed।

## ৬. চালিয়ে দেখুন

```powershell
php artisan serve --port=1350
```

http://127.0.0.1:1350 খুলুন। সব অ্যাকাউন্টের password: `password`

- Admin: `verification-admin@example.test`
- Citizen: `citizen-a@example.test`, `citizen-b@example.test`, `citizen-c@example.test`

পরীক্ষার ধাপগুলো `MANUAL_TESTING.md`-এ আছে।

## ৭. Commit ও Push (শুধু নিজের branch-এ)

```powershell
git branch --show-current
git add -A
git status
git commit -m "feat(identity): implement anonymous reporting and secure citizen verification"
git push -u origin feature/anonymous-reporting-citizen-verification
```

`git status`-এ `.env`, `storage/app/private/...` বা কোনো আসল NID ছবি দেখালে commit করবেন না। শুধু `docs/anonymous-reporting-verification/fixtures/fictional-nid-test-card.png` থাকবে, এটা কাল্পনিক টেস্ট কার্ড।
