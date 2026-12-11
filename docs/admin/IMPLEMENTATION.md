# Administrator panel implementation record

## Milestone 0: observed baseline

Audited on 11 December 2026 on `feature/admin-verification-panel`.

- PHP 8.2.12, installed Laravel 12.72.0, Blade, Tailwind 4, Vite 6.4.6.
- Existing citizen reporting, encrypted evidence vault, trust scoring, public directory, and initial admin workflow were preserved.
- Development uses local MySQL `truth_uncovered`. PHPUnit forcibly selects SQLite `:memory:`; `DatabaseIsolationTest` confirms isolation. No database reset was run.
- Controller syntax, administrator route middleware, Pint, and Blade compilation passed.
- Full baseline: **239 passed, 1,127 assertions**, matching the last recorded baseline exactly. The corrected controller has no remaining syntax error.
- Vite passed after running the existing build with filesystem access needed by esbuild. Its initial sandbox failure was an access error, not a source failure.
- The verification decision form rendered successfully in the existing report-details feature test.
- Initial Git state included modified authentication, middleware bootstrap, UI translations, site layout, and web routes, plus untracked admin implementation and a local-only seeder. These changes were retained.

## Integration decisions

- Verification and case lifecycle use the existing report status and history tables. Verification does not publish or create trust outcomes.
- Evidence review links to existing authorized vault routes. Encryption, original downloads, watermarks, and chain-of-custody behavior remain owned by the evidence module.
- Existing vault policy permits administrators to inspect draft evidence. The new administrator workspace independently excludes private drafts without changing that teammate contract.
- Publication uses a separately prepared public summary and the existing publication service. Submission is never treated as publication permission.
- Audit views reuse report history, evidence custody, and trust audit sources instead of copying those events.
- The initial history-note schema allowed 500 characters although review validation allowed 2,000; a scoped widening migration is required.

Later milestone results, deployment instructions, and the browser checklist are recorded with the completed implementation.

## Milestone 1: verification

- The service supplies the form's permitted transitions. Private drafts and terminal verification decisions remain protected.
- Status and latest history ID form a revision token; stale forms are rejected even after a review returns to the same status.
- Review errors and feedback support English and Bangla, field errors are accessible, and the form explains that verification is an internal assessment.
- History notes widen to `TEXT` with a rollback guard against truncating existing explanations.
- Focused result: **43 tests passed, 234 assertions** (28 original tests plus 15 new cases). PHP syntax, targeted Pint, and Blade compilation passed.
- Covered full-length Bangla reasons, invalid reasons, duplicates, stale forms/models, rollback, escaped notes, unexpected parameters, and CSRF with the test bypass explicitly disabled.

## Milestone 2: evidence workspace

- Added submitted-report evidence queue and detail pages, with search, status/type filters, counts, upload dates, pagination, and authorized vault links.
- Excluded drafts, deleted evidence, and reports with no evidence from the queue. Metadata pages never decrypt or modify originals.
- Reused existing preview/download policies, encryption, and chain-of-custody services. No annotation persistence or replacement encryption was introduced.
- New workspace tests: **10 passed, 103 assertions**. Combined admin/evidence regression: **118 passed, 606 assertions**. Scoped Pint, PHP syntax, Blade compilation, Vite, and route checks passed.

## Milestone 3: publication

- Added private one-to-one publication reviews and append-only publication events. Summaries start blank and contain a strict whitelist of separately prepared public fields.
- Authorization is an explicit administrator attestation recording the source/basis, actor, and time; it is never inferred from report submission. No citizen consent interface was added.
- Privacy clearance, publication approval, and explicit publishing are separate actions. Publishing/revocation require confirmation. Version checks reject stale decisions under a parent-row lock.
- Editing public content or replacing authorization resets approval/clearance and hides an existing public summary. Revocation and withdrawal hide both web and API directory visibility.
- Reused `PublicReportPublicationService` unchanged. Review updates, directory changes, and audit inserts share a transaction.
- Publication-focused result: **58 passed, 369 assertions**, including 48 backend cases and 3 presentation cases. Scoped Pint, PHP syntax, Blade, Vite, and protected route checks passed.
- Follow-up provenance check requires an approval timestamp before publishing. Publication-focused rerun: **59 passed, 374 assertions**.

## Milestone 4: central audit log

- Added a read-only SQL union across report status history, administrator evidence custody, trust score audits, and publication events.
- Search, administrator/action/date filters, deterministic ordering, and pagination execute in the database. State rendering accepts only known non-sensitive fields.
- Draft/citizen-only events are excluded; historical status/publication actors remain visible after demotion. Missing/deleted subjects retain identifiers without broken report links.
- New audit tests: **10 passed, 104 assertions**. Combined admin/publication check: **132 passed, 868 assertions**. Scoped Pint, syntax, Blade, Vite, and protected route checks passed.
- Legacy evidence custody records lack role snapshots. The central admin log can classify only currently identifiable administrator evidence actors; the original vault custody log remains available. Existing hard-delete cascades can remove legacy history; publication events retain independent subject identifiers.

## Milestone 5: dashboard

- Preserved real status totals, latest submissions, and trust/public-directory access. All status cards now open the matching queue filter.
- Added reports-with-evidence and awaiting-publication counts, recent administrator decisions, and independently ordered recently updated reports. All data comes from bounded database queries.
- Reused publication state definitions and the central audit query. Draft/deleted reports stay out of actionable dashboard content; categories and page messages are localized.
- Dashboard tests: **7 passed, 94 assertions**. Full Admin regression: **122 passed, 881 assertions**. Scoped Pint, syntax, Blade, and Vite passed.

## Milestone 6: case lifecycle

- Added a separate `Verified → ActionTaken → Closed` workflow, controller, route, form, and error bag. Initial verification retains its original transition rules.
- Extracted common locking, authorization, revision, reason validation, transaction, and history mechanics into a shared abstract service. Lifecycle requires a revision even for direct service calls.
- Reused report history, citizen status rendering, and audit queries. No statuses, publication behavior, trust outcomes, or migrations were added.
- Corrected malformed array-valued notes breaking validation redirects in both forms, with regression coverage.
- Focused lifecycle/verification: **75 passed, 406 assertions**. Full Admin regression: **154 passed, 1,053 assertions**. Syntax, scoped Pint, Blade, and route checks passed. All original 28 Admin tests remain unchanged.

## Milestone 7: integration and final verification

- Connected all sidebar destinations, localized navigation, added a skip link and visible keyboard focus, compact mobile navigation, and scoped long-input wrapping.
- Added small admin-only submission feedback with duplicate-submit prevention and browser-back restoration. Language/logout forms retain their native behavior.
- Localized queue category labels and corrected obsolete queue help text. Private admin responses use `no-store, private` and same-origin referrers.
- Final concurrency hardening rejects omitted verification snapshots once history exists. For history-free legacy records, a revision is captured before checking history and always checked under the lock. The original endpoint tests remain unchanged.
- Integration tests check role protection, real navigation/active state, equivalent nonempty translation keys, form labels/unique IDs, cache headers, route middleware, and explicitly enabled CSRF.
- Final full suite: **371 passed, 2,406 assertions, 0 failures, 0 skipped**, 18.51 seconds. This adds 132 tests to the exact 239-test baseline.
- Final Admin run: **160 passed, 1,351 assertions**. Full Pint and whitespace checks passed; 232 application/configuration/test PHP source files passed syntax checks. Blade clear/cache and Vite build passed (63 modules).
- Verified all 29 routes matching `admin`, including 11 central admin routes and the preserved trust/API routes. Central routes retain web authentication/admin authorization; privileged POSTs retain throttling and CSRF.
- Confirmed local MySQL environment and migration status, inspected SQL with `--pretend`, then applied only the three new migrations. Counts and SHA-256 fingerprints across 12 pre-existing data tables matched before/after. Both new tables remained empty.
- Rendered five admin indexes and three detail pages against actual local MySQL in both languages, without displaying private data or changing records. Browser/viewport and simultaneous live-MySQL testing remain part of the manual handoff.
- See [FINAL_REPORT.md](FINAL_REPORT.md), [MANUAL_TESTING.md](MANUAL_TESTING.md), and `scripts/export_admin_review.py` for the delivery and repeatable safe archive process.
- Archive-only sanitized seeders were loaded through a separate temporary PHPUnit bootstrap; the existing dependent tests passed **13 tests, 127 assertions**. Reflection checks confirmed the sanitized classes were exercised. Workspace originals remained untouched.
