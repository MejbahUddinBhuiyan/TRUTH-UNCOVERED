# Test report — December 11, 2026

## Reported execution after the UI patch

| Check | Result |
|---|---|
| `php artisan test --do-not-cache-result` | 414 passed, 2,675 assertions, 18.94 s |
| `vendor\bin\pint.bat --test` | 249 files passed |
| `npm.cmd run build` | 75 modules transformed; 611 ms; offline assets generated |
| `npx.cmd --no-install playwright test` | 18 passed (9 Chrome, 9 Edge), 24.1 s |
| `git diff --check` | No diagnostics reported |
| MySQL migration | Ran successfully; 20 migrations recorded |

The 38 storage and 12 dashboard harness tests run inside Playwright tests; do not count them again as independent Playwright executions. Total PHPUnit plus Playwright executions: 432. No failures reported in those runs. These results were supplied from the developer's Windows terminal, not rerun by the documentation generator.

New browser tests verify fixed-position safe-text dismissible toasts and checkbox selection/clearing. Existing coverage includes legacy vault storage, approved caches, offline navigation and failed-navigation fallback. Backend transfer tests cover ownership, conflicts, encrypted image/PDF uploads, retries, rollback, explicit submission and non-publication.

## Manual observations

Passed: service worker v7 activation; guest draft creation without prior account preparation; evidence preview and recovery while offline; search and editing; explicit account association; server sync; MySQL private draft persistence; final report submission; administrator review and watermarked evidence preview; explicit administrator publication; success/error toasts, styled buttons, selection checkboxes and Bangla interface; other-account vault visibility isolation.

Two fictional test records were observed: one submitted, one synced with no submission timestamp. The submitted record remained linked to the same report. The public summary appeared only after the developer reported explicitly approving and publishing it.

Not independently confirmed: automatic synchronization specifically triggered by reconnect without manual Sync now; Bangla toast rendering; full automated browser journey from guest creation to submission. Earlier intermittent login HTTP 429 resolved during manual testing but was not diagnosed. No claim that every possible scenario was tested.
