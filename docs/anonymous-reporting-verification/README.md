# Anonymous Reporting and Verified Citizen Badge

**Module 1 · Feature 3 · Member-3** — Truth Uncovered (CSE471, Group 7, Section 03)

> SRS: "The system will allow citizens to submit reports without showing their identity in the report. Registered users can also request a Verified Citizen badge, which admins can approve after reviewing the submitted NID image."

## What it does

| Part | Where |
|---|---|
| Anonymous is the default identity preference; public pages show **Anonymous Citizen / পরিচয় গোপন রাখা নাগরিক** | `reports/partials/_form.blade.php`, `PublicReporterLabel` |
| Public identity preview on the report form | `citizen/verification/partials/_identity-preview.blade.php` |
| "Verified Citizen attribution" allowed only with a current badge (checked on the server at submission) | `ReportService::validateReadyForSubmission` |
| Citizen requests a badge with a JPEG/PNG NID image + consent | `/citizen/verification` |
| Image validated, re-encoded (EXIF/GPS removed), encrypted, stored privately | `NidImageInspector`, `NidDocumentStorageService` |
| One active request per citizen (DB unique lock + row lock) | `citizen_verification_requests.active_lock` |
| Admin queue with stats, search, filters, sorting, pagination | `/admin/citizen-verification` |
| Protected image viewer (zoom, rotate, fit) — authorized and audited on every request | `.../{uuid}/document` |
| Start review → approve / reject → revoke, with version checks | `VerificationReviewService` |
| Verified Citizen badge component | `components/verified-citizen-badge.blade.php` |
| History + shared Audit Logs + email notification without document details | `citizen_verification_events`, `admin_audit_events` |
| Retention cleanup (dry run, hold, idempotent), scheduled daily | `php artisan verification:purge-documents` |
| English and Bangla everywhere | `lang/{en,bn}/verification.php` |

## Setup (on top of the existing project)

```powershell
php artisan verification:key        # writes IDENTITY_VERIFICATION_KEY to .env (separate from APP_KEY)
php artisan config:clear
php artisan migrate                 # 4 new migrations, no destructive changes
php artisan db:seed --class=CitizenVerificationDemoSeeder
npm.cmd run build
php artisan serve --port=1350
```

Fictional accounts (password `password`): `verification-admin@example.test` (admin), `citizen-a@example.test`, `citizen-b@example.test`, `citizen-c@example.test`.
A fictional card for manual uploads: `docs/anonymous-reporting-verification/fixtures/fictional-nid-test-card.png`.

## Tests

```powershell
php artisan test --filter=CitizenVerification
php artisan test
```

## Documents in this folder

`ARCHITECTURE.md` · `DATABASE_DESIGN.md` · `API_CONTRACT.md` · `SECURITY_REVIEW.md` · `DATA_RETENTION_POLICY.md` · `TEST_REPORT.md` · `MANUAL_TESTING.md` · `INTEGRATION.md` · `CHANGELOG.md` · `postman/`
