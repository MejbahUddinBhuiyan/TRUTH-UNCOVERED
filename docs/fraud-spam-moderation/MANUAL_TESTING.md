# Manual Testing & Faculty Evidence Guide (Port 1794)

## 1. Local Environment Startup (PowerShell + XAMPP)

1. Start **MySQL** in XAMPP Control Panel (Port `3307` in local configuration).
2. Run database migrations and seed fictional moderation fixtures:
```powershell
cd C:\Users\hp\OneDrive\Desktop\cse471\cse471_project_truthUncoverd\TRUTH-UNCOVERED
C:\xampp\php\php.exe artisan migrate
C:\xampp\php\php.exe artisan db:seed --class=ModerationDemoSeeder
```
3. Generate local Sanctum Bearer tokens for VS Code Postman:
```powershell
C:\xampp\php\php.exe artisan report:token mod-flagger-2@example.test
C:\xampp\php\php.exe artisan report:token trust-admin@example.test
```
4. Start Vite / ensure assets are built and run Laravel on port `1794`:
```powershell
npm.cmd run build
C:\xampp\php\php.exe artisan serve --port=1794
```

## 2. Browser Verification Walkthrough

1. **Citizen Flagging UI (`Screen 1`):**
   - Open `http://127.0.0.1:1794/public-reports/TU-REP-2026-910101` while logged out -> verify **Sign in to flag** prompt appears.
   - Sign in as `citizen-demo@example.test` / `password` -> click **Flag this report** (switch header language toggle to বাংলা to verify **রিপোর্টটি ফ্ল্যাগ করুন**).
   - Submit a flag reason + optional note (`0/1000` counter) -> confirm banner *"Your concern has been submitted for moderation review."* and reload to see *"You have already flagged this report."*
2. **Admin Moderation Dashboard & Queue (`Screen 2`):**
   - Sign in as `trust-admin@example.test` / `password` and click **Moderation** (**মডারেশন**) in the Admin Panel sidebar.
   - Verify all 8 DB-backed statistics and open `Moderation Review Queue` (`/admin/moderation/queue`) to test search, priority, status, reason, and category filters.
3. **Administrative Case Review & Public Hiding (`Screen 3`):**
   - Click **Review report** on `TU-REP-2026-910101`. Inspect **Flag reason distribution**, **Coordinated & pattern signals**, and **Timeline**.
   - Click **Start administrative review**, then choose **Hide report from public access**, check **Confirm policy violation**, enter a >=10-char explanation, and submit.
   - Visit `/public-reports/TU-REP-2026-910101` -> confirm it returns `404` and disappears from `/public-reports`.
4. **Repeat-Offender Management (`Screen 4`):**
   - Open **Repeat-Offender Management** -> inspect `Test Citizen 004` (`mod-offender@example.test`).
   - Issue a **Temporary reporting restriction** (e.g. `7` days), log in as `mod-offender@example.test`, verify restriction banner on `/dashboard` and verify report submission is blocked while saved drafts remain editable.
   - Return as admin and click **Revoke restriction early** with a documented reason, then inspect `/admin/audit` to see every recorded moderation event.

## 3. Recommended Evidence Screenshots

1. Citizen public report page showing the Flag modal in English and Bangla.
2. Admin Moderation Dashboard (`/admin/moderation`) showing 8 stats and active queue.
3. Admin Case Review page (`/admin/moderation/cases/{uuid}`) showing reason distribution bars and decision form.
4. Repeat-Offender profile (`/admin/moderation/offenders/{id}`) showing confirmed history and proportionate restriction actions.
5. VS Code Postman `POST /api/v1/reports/{ref}/flags` (`201 Created`) and `409 Conflict` / `403 Forbidden` responses.
