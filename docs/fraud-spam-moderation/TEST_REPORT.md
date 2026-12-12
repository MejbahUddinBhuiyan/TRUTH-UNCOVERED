# Automated Test & Verification Report — Fraud & Spam Moderation

- **Branch:** `sarika_22201794_02`
- **Test Database:** SQLite `:memory:` (`phpunit.xml`)
- **PHP Runtime:** PHP 8.2.12 (`C:\xampp\php\php.exe -d extension=sodium -d extension=gd -d extension=intl`)

## 1. Moderation Feature Suite (`tests/Unit/Moderation` & `tests/Feature/Moderation`)

Command:
```powershell
C:\xampp\php\php.exe -d extension=sodium -d extension=gd -d extension=intl vendor/bin/phpunit tests/Unit/Moderation tests/Feature/Moderation
```
Observed Result:
- **19 tests, 173 assertions — PASS (`0` failures, `0` errors)**

Covered Files:
- `tests/Unit/Moderation/ModerationServicesTest.php`
  - English & Bangla translation key parity (`lang/en/moderation.php`, `lang/bn/moderation.php`, `lang/en/admin.php`, `lang/bn/admin.php`)
  - Auto-queue threshold (`3` distinct flags), priority promotion (`5` -> `high`), non-auto-hide guarantee
  - Visibility hide/restore preservation of underlying report status and `EvidenceItem` records
  - Confirmed violation counting (excludes overturned and out-of-window decisions) and recommendation levels
- `tests/Feature/Moderation/CitizenFlaggingTest.php`
  - Bilingual EN/BN flag button & guest login prompt on `/public-reports/{reference}`
  - Unauthenticated rejection (web redirect & API 401)
  - Successful flagging + private identity protection
  - Self-flag block (`403 SELF_FLAG_FORBIDDEN`), duplicate active flag block (`409 DUPLICATE_FLAG`)
  - Draft/private/hidden rejection (`404`), validation checks (`422`), rate limit (`429`), active flagging restriction (`403 FLAGGING_RESTRICTED`)
- `tests/Feature/Moderation/ModerationQueueAndAbuseTest.php`
  - Threshold queueing, audit event `moderation.case_queued`, dismissal clearing lock, urgent flag (`exposure_of_personal_info`) immediate queueing, non-punitive burst signal notice
- `tests/Feature/Moderation/AdminModerationAndVisibilityTest.php`
  - Admin authorization enforcement across web and API routes (`403` / login redirect)
  - Admin dashboard stats, queue filters, `Moderation` navigation link, short reason rejection, stale version rejection (`409 STALE_MODERATION_CASE`)
  - Public visibility removal across `/public-reports`, search, direct detail route, and `/api/v1/public/reports*` on `hide_report` while preserving internal report/evidence data
  - Publication-gate respect on `restore_report` and `/admin/audit` integration
- `tests/Feature/Moderation/RepeatOffenderAndRestrictionsTest.php`
  - Offender listing and dossier details, warnings, temporary reporting restrictions, admin-account restriction guard (`422 CANNOT_MODERATE_ADMIN`)
  - Cross-channel reporting restriction enforcement across web report submission, Sanctum API submission, and Offline PWA submission while leaving drafts editable
  - Audited early revocation & automatic expiration

## 2. Full Repository Regression Suite

Command:
```powershell
C:\xampp\php\php.exe -d extension=sodium -d extension=gd -d extension=intl vendor/bin/phpunit
```
Observed Result:
- **OK (535 tests, 3442 assertions)** across all modules (Report Making, Evidence Vault, Trust Score, Anonymous & Citizen Verification, Offline PWA, Admin Panel, AI Duplicate Detector integration, and Fraud & Spam Moderation)

## 3. Code Style & Frontend Asset Build

- **Laravel Pint:** `C:\xampp\php\php.exe vendor/bin/pint --test` -> `{"tool":"pint","result":"passed"}`
- **Vite Production Build:** `npm.cmd run build` -> `✓ built in 2.03s` (`public/build/manifest.json` + offline assets)
