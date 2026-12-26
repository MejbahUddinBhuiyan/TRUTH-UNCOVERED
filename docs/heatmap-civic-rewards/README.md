# Truth Uncovered — Public Incident Heatmap & Civic Contributions Module

## Feature 1: Interactive Public Incident Heatmap (`GET /incident-map`, `GET /api/v1/public/heatmap/incidents`)
- Displays an interactive Leaflet + `leaflet.heat` heatmap over Bangladesh using regional administrative centroids (`App\Support\BangladeshGeo` + `config/bangladesh_geo.php`) built exclusively on top of `PublicCaseSummary::publiclyVisible()`.
- Supports regional grouping (`division` or `district`), division drilldown, category filtering, and inclusive incident date range filtering (`from_date`, `to_date`).
- Enforces strict privacy guarantees:
  - No private/draft/hidden reports, no user identities, and no exact street coordinates are ever returned.
  - Enforces a minimum threshold of 5 incidents per displayed geographic bucket (`min_threshold = 5`) and applies single-complement suppression so suppressed small counts cannot be deduced by subtraction from division/total counts.
- Supports **MapTiler API** integration (`config/maptiler.php`) with zero hardcoded secrets and an accessible regional breakdown table fallback whenever MapTiler is disabled or unreachable.

## Feature 2: Civic Points, Achievement Badges & Optional Public Leaderboard
- **Point Earning Rules (`config/civic_rewards.php`):**
  - `+10` points: Administrator-approved useful report follow-up (`ReportFollowUp`).
  - `+25` points: Administrator-approved & published educational article (`EligibleContributionContract` / `EducationalArticleContributionBridge`).
  - Positive/negative administrator adjustments (`admin_adjustment`), immutably logged in `civic_point_transactions` and `admin_audit_events`.
- **Anti-Abuse & Atomic Integrity Guarantees:**
  - Database `active_award_lock_key` unique index prevents duplicate active awards for the same contribution reference.
  - Reversals mark the original award as reversed, release `active_award_lock_key`, write a negative reversal entry, invalidate `civic_contribution_approvals`, and trigger badge re-evaluation (`BadgeEvaluationService::syncForUser()`).
  - Re-approval after invalidation is blocked by default (`civic_rewards.allow_reapproval_after_invalidation = false`).
  - Administrators cannot self-approve follow-ups/articles or adjust their own balances (`403 Forbidden`).
- **Privacy-First Optional Public Leaderboard (`GET /leaderboard`, `GET /api/v1/public/leaderboard`):**
  - Users default to opted-out/private (`is_public = false`).
  - Citizens explicitly opt in via `/my-contributions` (`POST /my-contributions/leaderboard-privacy`) or `PATCH /api/v1/my-contributions/preferences` with a sanitized 2–50 character display nickname (never an email address).
  - Uses deterministic competition ranking (`1, 2, 2, 4`) across paginated pages and versioned cache invalidation.
- **Admin Integration (`GET /admin/civic-contributions`, plus inline controls inside Case Tracking):**
  - Review pending citizen follow-ups directly inside a case (`#case-follow-ups`) or from `/admin/civic-contributions`.
  - View the approval/reversal ledger, inspect badge holder distribution, reverse awards, or record manual adjustments with required audit reasons.

## Local Setup & Seeding (XAMPP / Windows)
1. Configure `.env` database credentials (`DB_PORT=3307` on custom XAMPP if applicable) and optionally run migrations:
   ```powershell
   C:\xampp\php\php.exe artisan migrate
   ```
2. Build frontend assets (compiles Tailwind + `leaflet` + `leaflet.heat` bundle):
   ```powershell
   npm.cmd install
   npm.cmd run build
   ```
3. Optional local demo data (contains strictly fictional `@example.test` accounts and 200+ regional summaries):
   ```powershell
   C:\xampp\php\php.exe artisan db:seed --class=HeatmapAndCivicRewardsDemoSeeder
   ```
4. Serve on your assigned local port:
   ```powershell
   C:\xampp\php\php.exe artisan serve --port=1794
   ```
   - Demo citizen login: `citizen-demo@example.test` / `password`
   - Demo admin login: `civic-demo-admin@example.test` / `password`

## Automated Verification
Run PHPUnit (SQLite `:memory:` isolation defined in `phpunit.xml`):
```powershell
C:\xampp\php\php.exe -d extension=sodium -d extension=gd -d extension=intl vendor/bin/phpunit
```
Run Pint code style check:
```powershell
C:\xampp\php\php.exe vendor/bin/pint --test
```
