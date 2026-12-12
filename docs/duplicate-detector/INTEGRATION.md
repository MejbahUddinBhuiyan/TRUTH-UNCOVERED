# Integration notes for the group leader (Mejbah)

Branch: `feature/ai-duplicate-report-detector` (from `origin/main`). Open the PR against the branch you approve.

## Files that already exist and are touched (only 1)
`bootstrap/providers.php` : one line adds `\App\Providers\DuplicateDetectionServiceProvider::class`.
Everything else is new files. No edit to `ReportService`, `Report`, `routes/web.php` or any layout.

## What the provider does (self-contained)
- Gate `review-duplicates` = `User::isAdmin()` (uses the existing `users.is_admin` column).
- Observes `Report` (queues detection after commit when a report becomes `submitted` or its content changes).
- Loads `routes/duplicates.php` under `/admin/duplicates`, route names `duplicates.*`, middleware `web, auth, can:review-duplicates`.

## When merging with `feature/admin-verification-panel`
1. Add a nav link in `layouts/admin.blade.php`: `<a href="{{ route('duplicates.index') }}">{{ __('duplicates.nav') }}</a>`.
2. If you want the same convention as the other admin routes (`admin` middleware alias), add `'admin'` to the middleware array in `DuplicateDetectionServiceProvider::boot()` and rename routes to `admin.duplicates.` (the existing `AdminIntegrationTest` requires `admin` + `throttle` on `admin.*` routes).
3. Optionally record decisions in `AdminAuditEvent` too (the feature already keeps its own append-only `duplicate_review_events`).
4. My pages extend `layouts.site` so they work on `main`; switch to `layouts.admin` after merging.

## Env
`DUPLICATE_AI_URL`, `DUPLICATE_AI_KEY`, `QUEUE_CONNECTION=database`, queue worker with `--timeout=80`, AI service running on 127.0.0.1:8001.
`php artisan migrate` adds 4 tables: `duplicate_detection_runs`, `duplicate_report_matches`, `duplicate_report_links`, `duplicate_review_events`.
