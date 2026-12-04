# Integrating the Community Trust Score module

Module 3 · Member-3 · Branch `feature/community-trust-score`
Built on top of `feature/public-report-directory-ui` (commit `db76e60`).

This module was built **inside** the group repository, so it already shares the group's
users table, login, layout, language switcher and test setup. Merging is a normal Git merge;
nothing has to be copied by hand.

## 1. Files that belong to this module

**New files (owned by Trust Score):**

```
app/Console/Commands/Trust*.php
app/Enums/{InstitutionCategory,OutcomeClassification,TrustStatus,VerificationState}.php
app/Events/VerifiedOutcomeChanged.php
app/Http/Controllers/Api/V1/{InstitutionController,TrustController}.php
app/Http/Controllers/Api/V1/Admin/*
app/Http/Controllers/Web/Trust/*
app/Http/Requests/Trust/*
app/Http/Resources/Trust/*
app/Listeners/RecalculateInstitutionTrust.php
app/Models/{Institution,VerifiedCaseOutcome,InstitutionTrustScore,TrustScoreContribution,TrustScoreAuditLog}.php
app/Observers/VerifiedCaseOutcomeObserver.php
app/Policies/InstitutionPolicy.php
app/Providers/TrustServiceProvider.php
app/Services/Trust/*
app/Support/{Bangladesh,TrustDisplay}.php
config/{trust,bangladesh}.php
database/factories/{InstitutionFactory,VerifiedCaseOutcomeFactory}.php
database/migrations/2026_12_04_1000*_*.php   (6 files)
database/seeders/TrustDemoSeeder.php
lang/{en,bn}/trust.php
resources/views/trust/**
routes/{trust_api,trust_web}.php
tests/{Unit,Feature}/Trust/*
docs/trust/*
```

**Small edits to shared files (review these when merging):**

| File | Change |
|---|---|
| `app/Models/User.php` | `is_admin` boolean cast + `isAdmin()` method |
| `database/factories/UserFactory.php` | `admin()` state |
| `bootstrap/providers.php` | registers `TrustServiceProvider` |
| `routes/api.php` | one line: `require __DIR__.'/trust_api.php';` |
| `routes/web.php` | one line: `require __DIR__.'/trust_web.php';` |
| `resources/views/layouts/site.blade.php` | "Trust scores" link in desktop and mobile nav |

## 2. Tables

| Table | Owner | Notes |
|---|---|---|
| `institutions` | **Shared** — created here | Use this one table for Module 1 Member-4 (institution tagging) and Module 3 Member-2 (ranking). Do **not** create a second institutions table. |
| `verified_case_outcomes` | **Development stand-in** | Replace with real data (section 3). |
| `institution_trust_scores` | Trust Score | Keep |
| `trust_score_contributions` | Trust Score | Keep |
| `trust_score_audit_logs` | Trust Score | Keep |
| `users.is_admin` | Trust Score | Replace with the group's role system later if one is added — only `User::isAdmin()` needs to change. |

## 3. Replacing the synthetic fixtures with real verified outcomes

The engine needs, for each case: a stable `case_uuid`, the `institution_id`, a verification
state, a final outcome, an effective date and (optionally) the response time in days.

**Option A (simplest):** keep the `verified_case_outcomes` table and have the Case Review
module (Module 2) write a row whenever a case is verified, closed or disputed:

```php
VerifiedCaseOutcome::create([
    'case_uuid'          => $case->uuid,          // the real case's stable UUID
    'institution_id'     => $case->institution_id, // from Module 1 Member-4's tagging
    'verification_state' => 'verified',
    'outcome'            => 'resolved',            // resolved | partially_resolved | unresolved
    'effective_date'     => now()->toDateString(),
    'response_days'      => $case->first_response_days,
    'is_synthetic'       => false,
]);
```

Saving fires the observer, so the score recalculates automatically.

**Option B:** if the group's case table already holds these fields, change only
`TrustScoreRecalculator::eligibleCases()` to read from it, and dispatch
`App\Events\VerifiedOutcomeChanged($institutionId, 'case_status_changed')` from the Case Review
module whenever a case's status or outcome changes. Nothing else changes.

Mapping from Module 2's stages (Received → Verified → Under Investigation → Action Taken → Closed):

| Module 2 stage | `verification_state` | `outcome` |
|---|---|---|
| Received | `unverified` | `pending` |
| Verified / Under Investigation | `verified` | `pending` (does not count yet) |
| Action Taken / Closed — fully fixed | `verified` | `resolved` |
| Closed — partly fixed | `verified` | `partially_resolved` |
| Closed — no action after deadline | `verified` | `unresolved` |
| Rejected / Disputed | `disputed` or `ineligible` | `pending` |

**Important:** a published public summary (Module 3 Member-1's directory) must **not** create an
eligible outcome on its own. Publication is not verification.

## 4. How changes trigger recalculation

`VerifiedCaseOutcome` saved/deleted → `VerifiedCaseOutcomeObserver` → `VerifiedOutcomeChanged`
event → `RecalculateInstitutionTrust` listener (auto-discovered) → `TrustScoreRecalculator`.
Editing only `review_note` does not recalculate. Moving an outcome to another institution
recalculates both. The listener is synchronous; add `implements ShouldQueue` to queue it —
recalculation is idempotent, so retries are safe.

Manual: `php artisan trust:recalculate --all`, the admin API, or the admin page.

## 5. Public and private endpoints

| Method | URL | Access |
|---|---|---|
| GET | `/api/v1/institutions` | Public |
| GET | `/api/v1/institutions/{uuid}` | Public (active only) |
| GET | `/api/v1/institutions/{uuid}/trust` | Public (active only) |
| GET | `/api/v1/trust/methodology` | Public |
| GET | `/api/v1/trust/compare` | Public |
| POST | `/api/v1/admin/institutions` | Sanctum + admin |
| PATCH | `/api/v1/admin/institutions/{uuid}` | Sanctum + admin |
| POST | `/api/v1/admin/institutions/{uuid}/trust/recalculate` | Sanctum + admin |
| GET | `/api/v1/admin/institutions/{uuid}/trust/audit-logs` | Sanctum + admin |
| GET | `/api/v1/admin/institutions/{uuid}/outcomes` | Sanctum + admin |
| POST/PATCH/DELETE | `/api/v1/admin/outcome-fixtures[/{id}]` | Sanctum + admin |
| GET | `/trust`, `/trust/institutions`, `/trust/institutions/{uuid}`, `/trust/methodology`, `/trust/compare` | Public web |
| * | `/admin/trust/**` | Session login + `can:manage-trust` |

Public responses are built only by `App\Services\Trust\PublicTrustView`: they never include the
unpublished estimate, case UUIDs, review notes or reviewer identities.

## 6. Merging routes and policies

Routes live in `routes/trust_api.php` and `routes/trust_web.php`, each pulled in by one
`require` line, so merge conflicts stay tiny. Authorization: `InstitutionPolicy` (auto-discovered)
and the `manage-trust` gate in `TrustServiceProvider`.

## 7. Development-only pieces — do NOT ship to a real deployment

- `database/seeders/TrustDemoSeeder.php` (fictional data and the demo admin
  `trust-admin@example.test` / `password`; the admin is skipped when `APP_ENV=production`).
- The admin "synthetic outcome" forms and `/api/v1/admin/outcome-fixtures` endpoints, once real
  outcomes come from Module 2.
- `php artisan trust:token` (Postman helper).

The six migrations themselves are **not** development-only — keep them.

## 8. Tests that must keep passing

```powershell
php artisan test
```

All 140 tests: the group's original 78 plus 62 Trust Score tests
(`tests/Unit/Trust`, `tests/Feature/Trust`). Tests run on in-memory SQLite
(`phpunit.xml` + `DatabaseIsolationTest`), never on MySQL.
