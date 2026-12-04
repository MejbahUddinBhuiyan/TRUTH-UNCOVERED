# Integrating the Report Making Module

Module 1 · Member-4 · Irfath Ara Sarika (`22201794`) · Branch `sarika_22201794`

This module is built inside the Group 7 Laravel 12 repository (`Truth Uncovered`), sharing `users`, `institutions`, Sanctum authentication, `config/bangladesh.php` (`App\Support\Bangladesh`), `TrustDisplay`, `layouts/site.blade.php`, and the bilingual `en`/`bn` locale middleware.

## 1. Files Owned by Report Making

```text
app/Console/Commands/ReportTokenCommand.php
app/Enums/{IdentityDisplayMode,ReportCategory,ReportStatus}.php
app/Exceptions/ReportStateException.php
app/Http/Controllers/Api/V1/ReportController.php
app/Http/Controllers/Web/ReportController.php
app/Http/Requests/Reports/{ReportFilterRequest,StoreReportRequest,UpdateReportDraftRequest}.php
app/Http/Resources/Reports/{ReportResource,ReportStatusHistoryResource}.php
app/Models/{Report,ReportStatusHistory}.php
app/Policies/ReportPolicy.php
app/Services/Reports/{ReportReferenceGenerator,ReportService}.php
database/factories/ReportFactory.php
database/migrations/2026_12_04_200100_create_reports_table.php
database/migrations/2026_12_04_200200_create_report_status_histories_table.php
database/seeders/ReportDemoSeeder.php
docs/reports/*
lang/{en,bn}/report_making.php
resources/views/reports/**
routes/{report_api,report_web}.php
tests/Unit/Reports/ReportReferenceGeneratorTest.php
tests/Feature/Reports/*
```

**Shared file edits:**
- `app/Models/User.php` — added `reports(): HasMany`
- `routes/api.php` & `routes/web.php` — added `require __DIR__.'/report_api.php';` and `require __DIR__.'/report_web.php';`
- `resources/views/layouts/site.blade.php` & `resources/views/dashboard.blade.php` — added authenticated links and counts
- `lang/{en,bn}/{ui,dashboard}.php` — added navigation & dashboard keys

## 2. Integration Contracts for Other Group Modules

### A. Encrypted Evidence Vault Uploader (Module 1, Member-2)
- Attach evidence files to `reports.id` or `reports.uuid` via a foreign key `report_id` (`constrained('reports')->cascadeOnDelete()`).
- Use `ReportPolicy::view` / `ReportPolicy::update` (or check `$report->user_id === $user->id`) so citizens can only attach evidence to their own drafts/reports, and only authorized reviewers can inspect encrypted/watermarked copies.
- Never copy private evidence paths into `public_case_summaries`.

### B. Offline PWA Reporting (Module 1, Member-1)
- `reports.client_draft_uuid` (`uuid`, nullable, unique) matches `offline_drafts.client_uuid`.
- When an offline draft is promoted to a full report or submitted after reconnection, pass `client_draft_uuid => $offlineDraft->client_uuid` into `ReportService::createDraft()` or `createAndSubmit()`. Idempotency prevents duplicate reports if the PWA retries a sync request.
- Once promoted, set `offline_drafts.submitted_at = $report->submitted_at` and `offline_drafts.status = 'submitted'`.

### C. Case Review & Management (Module 2)
- New citizen submissions enter `reports.status = 'submitted'` with a unique `reports.reference` (`TU-REP-YYYY-NNNNNN`) and stable `reports.uuid`.
- Citizens are blocked (`status => prohibited` in requests and `ReportService::ALLOWED_FIELDS`) from setting `verified`, `action_taken`, `closed`, or `rejected`.
- Module 2 reviewer controllers/services should transition `reports.status` (`submitted` -> `under_review` -> `needs_info` -> `verified` -> `action_taken` -> `closed` / `rejected`) and append rows to `report_status_histories` (`report_id`, `changed_by`, `from_status`, `to_status`, `note`).

### D. Public Verified Report Directory (Module 3, Member-1)
- Submitting a report NEVER creates a `public_case_summaries` record automatically.
- Only after Module 2 review and privacy clearance should the trusted review workflow call `App\Services\PublicReportPublicationService::sync([...])`:

```php
app(PublicReportPublicationService::class)->sync([
    'reference' => $report->reference,
    'approval_status' => 'approved',
    'publication_requested' => true,
    'privacy_cleared' => true,
    'title' => $sanitizedTitle,
    'summary' => $sanitizedSummary, // strip PII, exact home addresses, and evidence links
    'category' => $report->category->value,
    'division' => $report->division,
    'district' => $report->district,
    'institution_name' => $report->institution?->name ?? $report->institution_name,
    'incident_date' => $report->incident_date?->format('Y-m-d'),
]);
```

### E. Community Trust Score Engine (Module 3, Member-3)
- `reports.institution_id` references the shared `institutions` table (`institutions.id`).
- When Module 2 verifies or closes a report linked to an institution (`$report->institution_id !== null`), write to `verified_case_outcomes` using `'case_uuid' => $report->uuid` and `'institution_id' => $report->institution_id`, as documented in `docs/trust/INTEGRATION.md`:

```php
VerifiedCaseOutcome::create([
    'case_uuid' => $report->uuid,
    'institution_id' => $report->institution_id,
    'verification_state' => 'verified',
    'outcome' => 'resolved', // resolved | partially_resolved | unresolved
    'effective_date' => now()->toDateString(),
    'response_days' => $responseDays,
    'is_synthetic' => false,
]);
```
