# Manual testing (Feature 1)

Use a **separate demo database** (never your normal development database).

```powershell
# .env:  DB_DATABASE=truth_uncovered_admin_impact_dev   (create it in phpMyAdmin first)
php artisan config:clear
php artisan migrate
php artisan db:seed --class=MultiAdminDemoSeeder
npm.cmd run build
php artisan serve
```

Fictional accounts (password `password`):
* Admins: `admin-ayesha@example.test`, `admin-rahim@example.test`, `admin-nusrat@example.test`
* Citizens: `demo-citizen-1@example.test`, `demo-citizen-2@example.test`, `demo-citizen-3@example.test`

Demo reports use references `TU-REP-2026-910001` … `910009` (submitted, under review, awaiting evidence,
evidence responded, verified, assigned, reassigned + action taken, rejected, closed).

## Checklist
1. **Dashboard** (`/admin/dashboard`): "Case workflow" cards show counts; click each → filtered list.
2. **Queue** (`/admin/reports`): try reference `910004`, district, organization, evidence-request and date filters;
   remove a filter with its chip; check pagination keeps filters.
3. **Workflow A**: as Ayesha open `910002` (under review) → *Evidence requests* → send request.
   Log in as citizen 2 → *My reports* → case page → upload a file in the Evidence Vault → send response.
   Log in as Rahim → open report → see "Response received" → *Case review*: Resume review → Verify.
4. **Workflow B**: reject a report with a category and internal note; citizen sees only the reason.
5. **Workflow C**: on a verified report assign an organization; as another admin reassign; history shows both.
6. **Workflow D**: open the same under-review report in two browsers as two admins; verify in one, then try to reject
   in the other → message "This report has been updated by another administrator…".
7. **Organizations** (`/admin/organizations`): add, edit, deactivate; inactive ones disappear from the assign list.
8. **Email log** (`/admin/email-notifications`): demo records show Accepted/Failed/Delivery unknown/Skipped.
9. Switch **English/বাংলা** on each page; check 360 px (DevTools device toolbar), 768 px, 1366 px widths.
10. Optional real email: follow `BREVO_SETUP.md` with your own address only.

# Manual testing (Feature 2 — Impact Stories)

```powershell
php artisan db:seed --class=ImpactStoryDemoSeeder
```
Fictional admins (password `password`): author `story-author@example.test`, reviewer `story-reviewer@example.test`.
The seeder creates 13 stories: 7 published, plus draft, pending review, changes requested, approved, rejected, archived.

1. Visit `/impact-stories` (logged out): 7 cards, 3 per row on desktop, 2 on tablet, 1 on mobile. Try search, category,
   location, outcome type and date filters; Clear Filters.
2. Open a story: sections 1–4, mint outcome card, related stories, Copy link ("Link copied."), Facebook/WhatsApp/LinkedIn
   open new tabs, "Share…" appears on phones that support it. Switch to বাংলা.
3. As the author open **Admin → Impact Stories**: stats cards and filters. Open the "pending" story: you cannot review your own.
4. As the reviewer: approve (tick the privacy confirmation) → Publish → it appears publicly.
5. Withdraw a published story with a reason → it disappears from `/impact-stories` and its old URL shows 404.
6. On an admin report page (Action Taken/Closed case) use **Documented outcome**: record as one admin, verify as another,
   then "Create impact story". Try putting a phone number or "5000 taka" in the text → submission is blocked.
