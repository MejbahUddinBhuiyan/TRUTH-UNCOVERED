# Security Review — Fraud & Spam Moderation

| Security Area | Threat Addressed | Implemented Defense |
|---|---|---|
| Authentication | Unauthenticated users submitting flags or accessing moderation queues | Web routes guarded by `auth` / `auth + admin`; API routes guarded by `auth:sanctum` / `admin` |
| Authorization / IDOR | Citizen calling admin moderation endpoints or accessing private/unpublished drafts | Route middleware (`['auth', 'admin', 'can:manage-moderation']`), `ModerationCasePolicy`, `ReportFlagPolicy`, and `ReportFlagService::isEligibleForFlagging()` |
| Self-Flagging | Author gaming queue or suppressing their own submission | Explicit author check returning HTTP 403 `SELF_FLAG_FORBIDDEN` |
| Privilege Escalation | Non-admin sanctioning administrators or citizens tampering with offender lists | `RepeatOffenderService::issueAction()` rejects admin targets (`422 CANNOT_MODERATE_ADMIN`); `offendersQuery()` excludes `is_admin = true` |
| Duplicate Flagging & Race Conditions | Concurrent double submissions creating multiple active flags or duplicate active cases | `DB::transaction()` + `lockForUpdate()` on `Report` and `ModerationCase` + `active_lock_token` and `active_lock_report_id` DB unique constraints |
| Stale Admin Decisions | Concurrent admins overwriting visibility or status blindly | Optimistic version column `moderation_cases.version` returning `409 STALE_MODERATION_CASE` on mismatch |
| Abuse & Spam Flooding | Automated brigading or spam submissions on flag endpoints | Named rate limiter `moderation-flags` (configurable user/hour & IP/hour caps) returning `429 Too Many Requests` |
| Cross-Channel Restriction Bypass | Restricted citizen submitting reports via Offline PWA or API instead of web | `RepeatOffenderService::activeReportingRestriction()` enforced inside `ReportService::submitReport()`, covering Web, API, and Offline PWA confirmSubmission |
| Flagger Identity Privacy | Retaliation against citizens who flag abusive or sensitive reports | Flagger names/emails are never exposed in public report views; admin case review displays `USR-XXXXX` anonymized labels for individual notes |
| XSS & Injection | Script injection in flag explanations or admin decision reasons | Form Request validation (`max:1000` / `10..2000`), Eloquent parameterized queries, and Blade `{{ ... }}` output encoding |
| Audit Non-Repudiation | Missing or alterable accountability records | Append-only `moderation_decisions` and `admin_audit_events` (`UPDATED_AT = null`) |
