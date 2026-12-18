# Gap analysis (Phase 1)

Base branch inspected: `origin/feature/analytics-bribe-gemini` (commit `cc89793`, includes `module-2`,
offline reporting, case lifecycle and citizen follow-ups). Baseline: `php artisan test` → **705 passed, 0 failed**.

## Existing functionality (reused, not duplicated)
| Area | Existing implementation reused |
|---|---|
| Admin auth | `users.is_admin`, `admin` middleware, `User::isAdmin()` — multiple admins already supported |
| Statuses | `ReportStatus` (draft…rejected incl. `needs_info`), `CaseStage` |
| Decisions | `AdminReportVerificationService` / `AdminReportLifecycleService` (row lock, revision hash, status history) |
| Follow-ups | `ReportFollowUp` + `CaseTrackingService` + Track Case page (`reports/case.blade.php`) |
| Evidence | Encrypted Evidence Vault (`EvidenceVaultService`), upload allowed while `needs_info` |
| Audit | `admin_audit_events` + `AdminAuditLogQuery` (unified audit page) |
| Publication | `PublicationReview` / `PublicCaseSummary` (untouched; verification still does not publish) |
| Trust outcomes | `verified_case_outcomes` (trust-score input — kept separate from impact-story outcomes) |

## Missing (built)
- Structured evidence requests and citizen responses → `report_evidence_requests`
- Rejection categories + private internal notes per decision → `report_review_decisions`
- Organizations (separate from reported Institutions) + management UI → `organizations`
- Organization assignment, reassignment, progress, history → `report_organization_assignments`, `report_assignment_events`
- Brevo email integration with delivery records → `BrevoEmailService`, `SendEmailNotification`, `email_notifications`
- Preferred email language → `users.preferred_locale`
- Extended queue filters, dashboard workflow cards, required stale-decision message

## Required corrections
- The stale-decision message was changed to the exact required text
  ("This report has been updated by another administrator. Please refresh the page to review the latest status.").

## Potential integration conflicts
- Shared files edited minimally (see `CHANGED_FILES.md`): `routes/web.php` (one `require`), `bootstrap/providers.php`
  (one provider), `Report` model (relations + one scope), `ReportReviewController` (filters + decision details),
  admin/case Blade pages (`@include` lines), `lang/*/admin.php` (audit labels), `config/services.php`, `.env.example`, `phpunit.xml`.
- New panels are injected with **view composers**, so existing controllers did not need rewriting.

## Security considerations
- Every route: `auth` + `admin` middleware (admin) or owner policy (`viewCase`) for citizens; services re-check `isAdmin()`.
- Optimistic concurrency (revision hashes / version columns) + `lockForUpdate` + unique `active_lock` columns.
- Internal notes, assignment reasons and organization contacts are never passed to citizen views or emails.
- Brevo key only in `.env`; never logged, rendered or stored; error codes are sanitized.

## Feature 2 — Impact Stories
- No impact-story, story-review or documented-outcome tables existed. `verified_case_outcomes` belongs to trust
  scores and has a different meaning, so a new `case_outcomes` table was created instead of changing it.
- `PublicCaseSummary` (approved public summary) is reused only as an optional link from a story page when it is
  currently public.
- The public site layout had no metadata hook: a `@stack('meta')`, an overridable description and `@stack('scripts')` were added.
- Eligibility policy used (no existing policy): case status Action Taken or Closed **and** a verified documented outcome.
