# Integration notes

Built on branch **`feature/admin-verification-panel`** (`bd957b6`), which already contains module-1 (auth, report making, public directory, evidence vault, trust score) and the admin panel. It needs that branch: the admin middleware, admin layout and `admin_audit_events` come from it.

## Shared files changed (small, commented edits)

| File | Change |
|---|---|
| `app/Models/User.php` | `citizen_verified_at` cast, `isVerifiedCitizen()`, two relations |
| `app/Services/Reports/ReportService.php` | submission check: `verified_citizen` mode needs a current badge |
| `app/Services/Evidence/EvidenceKeyring.php` | optional 3rd constructor argument `$domain` (default unchanged, evidence keeps working) |
| `app/Services/AdminAuditLogQuery.php` | 6 new action names for the audit filter |
| `bootstrap/providers.php` | `CitizenVerificationServiceProvider` |
| `routes/web.php`, `routes/api.php` | one `require` line each |
| `routes/console.php` | daily schedule for retention cleanup |
| `resources/views/reports/partials/_form.blade.php` | badge requirement hint + public identity preview |
| `resources/views/public-reports/show.blade.php` | one "Reporter" line |
| `resources/views/dashboard.blade.php` | badge + verification card |
| `resources/views/layouts/admin.blade.php` | "Citizen Verification" nav item |
| `lang/{en,bn}/admin.php` | audit action/subject labels |
| `lang/{en,bn}/report_making.php` | new text for the Verified Citizen identity option |
| `.env.example` | `IDENTITY_VERIFICATION_KEY` |

Everything else is new. No new Composer or npm packages.

## Likely conflicts

`User.php`, `ReportService.php`, the report form, `dashboard.blade.php`, `layouts/admin.blade.php`, routes and `lang/*/admin.php` are also edited by other members. Resolve by keeping both sides; each of my edits is a self-contained block marked "Member-3".

## Every teammate after merge

```powershell
php artisan verification:key
php artisan migrate
```
