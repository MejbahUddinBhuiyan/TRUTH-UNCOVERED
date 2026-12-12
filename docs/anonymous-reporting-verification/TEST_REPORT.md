# Test report

## Where these results come from

Run on 2026-12-11 by the assistant in a Linux sandbox (PHP 8.3.6, Laravel 12.72.0, SQLite in memory as set by `phpunit.xml`), on branch `feature/anonymous-reporting-citizen-verification` built from `feature/admin-verification-panel` (`bd957b6`).

**These are not your results.** Re-run every command on your Windows machine and write your own numbers in the table at the end.

| Command | Result |
|---|---|
| Baseline `php artisan test` on `bd957b6`, before any change | 375 passed, 0 failed |
| `php artisan test --filter=CitizenVerification` | **60 passed (339 assertions)**, 0 failed, 0 skipped |
| `php artisan test` (whole project) | **435 passed (2796 assertions)**, 0 failed, 0 skipped |
| `vendor/bin/pint --test` | passed |
| `git diff --check` | no whitespace errors |
| `npm run build` | **not run in the sandbox** (npm failed there because of the network). Run it yourself. |
| Browser / Playwright tests | **not executed.** Use `MANUAL_TESTING.md`. |

A manual HTTP smoke test on a real SQLite file also passed: seeder → admin queue → start review → protected image (PNG, `Cache-Control: no-store`) → approve → audit log entry → citizen dashboard badge. Another citizen requesting the image got 403.

## What the 60 new tests cover

| File | Covers |
|---|---|
| `Unit/CitizenVerification/CitizenVerificationStatusTest` | allowed and forbidden transitions; which states are active |
| `Unit/CitizenVerification/NidImageInspectorTest` | PNG and JPEG accepted; PHP, SVG, HTML, PDF, EXE and GIF rejected; mismatched extension; empty, too small, too large and corrupt files; decompression-bomb header; EXIF/GPS and trailing data removed |
| `Feature/CitizenVerification/CitizenVerificationRequestTest` | guests blocked; English and Bangla pages; pending request stored encrypted outside `public/`; consent and image required; malicious files store nothing; duplicate request blocked (app check and database unique lock); failed DB write leaves no orphan file; missing key gives 503 and stores nothing; logs contain no image data; ownership; cancel; resubmit after rejection; admins and verified citizens blocked; badge cannot be self-assigned; API |
| `Feature/CitizenVerification/AdminVerificationReviewTest` | queue access, filters and search; Bangla navigation; image only for admins, with no-store headers and audit entries; not reachable through evidence or storage routes; tampered or missing file fails closed; full approval; checklist and confirmation required; rejection with private internal note; invalid transitions; stale second-admin decision blocked; revocation keeps reports and history; no self-review; service refuses non-admins; notification contains no document data |
| `Feature/CitizenVerification/AnonymousReportingAndBadgeTest` | anonymous is the default; public preview; verified and unverified citizens can report anonymously; Verified attribution needs a badge; no automatic review or publication; public HTML, API and directory leak no name, email, `user_id` or `TU-VER-`; Bangla label; badge falls back after revocation; protected alias stays anonymous; badge shown only to currently verified users; trust scores unchanged |
| `Feature/CitizenVerification/VerificationRetentionTest` | dry run; only expired files erased and history kept; idempotent, including missing files; retention hold; failed deletion reported; evidence files untouched; retention dates set by decisions; schedule registered; seeder runs safely twice |

## Not covered by automated tests

- The offline PWA module is not in this branch, so offline synchronization of the anonymity preference could not be tested. `identity_preference` is an ordinary report field there, so it should travel with drafts. Check this after integration.
- Real MySQL row-lock contention. SQLite serializes writes, but the unique `active_lock` index is tested.
- Visual and responsive layout at 320–1024 px.

## Your results (fill in)

| Command | Tests | Assertions | Failed | Skipped |
|---|---|---|---|---|
| `php artisan test --filter=CitizenVerification` | | | | |
| `php artisan test` | | | | |
| `.\vendor\bin\pint.bat --test` | | | | |
| `npm.cmd run build` | | | | |
