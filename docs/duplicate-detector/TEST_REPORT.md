# Test report

Only record results you actually ran. Paste real output under each command.

## A. Sandbox run by the assistant (Linux, PHP 8.3, Python 3.12) — NOT your machine
Run against a copy of the Mejbah zip (branch `feature/admin-verification-panel`), with the feature files added.

| Command | Result |
|---|---|
| `php artisan test` (baseline, before feature) | 6 failed, 369 passed — the 6 failures are in `Tests\Feature\Evidence\*` / `FileInspectorTest` (evidence vault environment), unrelated to this feature |
| `php artisan test` (with feature) | 6 failed (same 6), 411 passed (+42 new duplicate tests, 0 regressions) |
| `php artisan test tests/Feature/DuplicateDetection` | 42 passed (199 assertions) |
| `pint --test` on all new PHP files | PASS (40 files) |
| `python -m pytest -q` (ai-service) | 44 passed, 4 skipped (real-model tests need `RUN_MODEL_TESTS=1`) |
| `ruff check app tests scripts` | clean |
| `python scripts/evaluate.py --embedder hashing` | runs end to end (smoke test only, not AI quality) |

**Not run in the sandbox:** the real Sentence-Transformer (no model download access), `npm run build`, MySQL, real Laravel→FastAPI→queue-worker integration, browser/mobile checks.

## B. Your machine (fill in)
| Command | Result | Date |
|---|---|---|
| `php artisan test` (baseline before feature) | | |
| `php artisan test` (after feature) | | |
| `php artisan test --filter=Duplicate` | | |
| `vendor\bin\pint --test` | | |
| `npm.cmd run build` | | |
| `python -m pytest -v` | | |
| `$env:RUN_MODEL_TESTS="1"; python -m pytest tests\test_real_model.py -v` | | |
| `python scripts\evaluate.py --sweep-floor` | | |
| End-to-end A/B/C scenario (MANUAL_TESTING.md) | | |
| Browser tests (manual, desktop + phone width) | | |

## Bugs found and fixed during development
- Python `\w` split Bangla vowel signs, breaking Bangla place-name matching ⇒ replaced by Unicode-category tokenizer (`word_tokens`), covered by `test_bangla_and_english_district_names_match`.
- `AdminIntegrationTest` (admin branch) requires the `admin` middleware on every `admin.*` route ⇒ duplicate routes are named `duplicates.*` (URL still `/admin/duplicates`).

## Known limitations
Pending analysis for a report edited while its job is running is not re-queued until the next edit; CSRF is enforced by Laravel but Laravel's test client disables it, so verify manually; highlighting of matching text is intentionally not implemented (all text is escaped plain text).
