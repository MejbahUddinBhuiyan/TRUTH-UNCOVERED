# Truth Uncovered — Fraud and Spam Moderation (Module 2, Feature 4)

Bilingual (English / Bangla) moderation subsystem for **Truth Uncovered**, implementing CSE471 System Analysis and Design Group 7, Section 03, Member 4 (Feature 4): **Report Flagging, Administrative Review Queue, Report Visibility Control, and Repeat-Offender Management**.

## Official Requirement

> "The system will let users flag fake or abusive reports. It will place heavily flagged reports into a review queue and let admins hide reports or take action against repeat offenders."

## Key Capabilities

1. **Citizen Report Flagging (Web + REST API v1)**
   - Authenticated citizens (excluding the report author) can flag eligible public reports using 9 standardized reason codes and up to 1,000 characters of optional explanation.
   - Prevents duplicate active flags (`active_lock_token` DB constraint + HTTP 409), enforces per-user & IP rate limiting (HTTP 429), protects reporter/flagger identities from public views, and enforces temporary flagging restrictions.
2. **Automatic Moderation Queue Engine**
   - Evaluates active eligible flags inside a row-locked DB transaction (`ModerationQueueService`).
   - Queues a single unresolved `ModerationCase` once the configurable threshold (`config('moderation.queue_threshold')`, default `3`) is reached — or immediately (`priority = urgent`) for sensitive personal info / safety concerns.
   - **Never automatically hides reports or marks reports as fake/false.**
3. **Unified Administrator Moderation Workspace**
   - Integrated inside the existing Admin Panel (`/admin/moderation`) with **Moderation / মডারেশন** navigation, 8 DB-backed statistics, filterable/searchable review queue, Flag Reason Distribution chart, Coordinated Pattern signals (non-punitive), Timeline, and optimistic-locked (`version`) Administrative Decision recording.
4. **Report Visibility Separation**
   - Hiding a report updates `reports.moderation_visibility = 'hidden'` and filters it out of `PublicCaseSummary::scopePubliclyVisible()`, removing it from all web and public API directories without deleting underlying reports, evidence vault records, status histories, or trust score records.
5. **Repeat-Offender Detection & Proportionate Sanctions**
   - Tracks explicit administrator-confirmed violations over a configurable rolling window (`90` days default) and supports proportionate actions: `warning`, `temporary_reporting_restriction`, `temporary_flagging_restriction`, and audited early revocation.
   - Active reporting restrictions enforce server-side blocks across web report submission, REST API submission, and Offline PWA final submission while keeping saved drafts intact.

## Quick Local Verification (Port 1794)

```powershell
php artisan migrate
php artisan db:seed --class=ModerationDemoSeeder
php artisan report:token mod-flagger-1@example.test
php artisan report:token trust-admin@example.test
php artisan serve --port=1794
```

## Documentation Index

- [Architecture & Flow Diagrams](ARCHITECTURE.md)
- [Database Design & ERD](DATABASE_DESIGN.md)
- [REST API v1 Contract](API_CONTRACT.md)
- [Moderation Policy & Safeguards](MODERATION_POLICY.md)
- [Security Review](SECURITY_REVIEW.md)
- [Manual Testing & Screenshot Guide](MANUAL_TESTING.md)
- [Automated Test Report](TEST_REPORT.md)
- [Changelog](CHANGELOG.md)
- [Postman Collection](FraudSpamModeration.postman_collection.json)
