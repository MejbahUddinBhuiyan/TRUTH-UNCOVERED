# Case lifecycle and follow-up tracking — Parts 1–3

Project: Truth Uncovered. Branch: `feature/case-lifecycle-follow-up`.
Baseline: `576ccec` (supplied baseline: 549 Laravel tests, 3702 assertions).
Scope: FR-2.1–FR-2.5 backend, bilingual frontend and final integration/security.
Current phase: **Part 3 complete — final review export and independent manual testing**.
Phase A (Part 2) was completed and verified on 16 December 2026: 41 focused
Laravel tests / 295 assertions and 34/34 Chrome/Edge case/PWA checks passed.
Current verification status and exact resume instructions are at the end.

## Inspection and decisions

- Reuse `ReportService::submitReport()` for both online and offline submission,
  existing `ReportStatus`/`ReportStatusHistory`, administrator verification and
  lifecycle services, UUID route binding, report policy and session middleware.
- Keep all eight report workflow states. Add a separate nullable `case_stage`
  and revision counter; pre-verification Under Review remains Received and never
  implies Under Investigation.
- Reuse `AdminAuditEvent` for case-stage history: public explanation in the
  stage snapshot; private reviewer notes in its separate `reason` column.
  Citizen tracking uses explicit projections, never raw audit serialization.
- Add one follow-up child table because existing report histories and evidence
  records cannot represent immutable citizen text submissions with retry identity.
- New submissions persist Received. Historical reports derive a compatible stage
  from their real existing workflow status without backfill or synthetic events.
- Stage graph: Received → Verified only through existing Under Review verification;
  Verified → Under Investigation → Action Taken → Closed. Keep the existing
  Verified → Action Taken shortcut for compatibility; never invent investigation
  history. Draft/rejected/closed reports cannot advance.
- Follow-ups are owner-only, text-only, immutable and idempotent. New follow-ups
  are disallowed for drafts, closed and rejected reports. Identical prior retries
  may return their existing receipt after closure/rejection. Follow-ups never
  save the original report, change stages, publish or enter independent AI detection.

## Implementation checkpoint

Backend implementation and combined validation are complete. No development
migration or existing-data operation has been performed.

- `CaseStage` and `Report::effectiveCaseStage()` distinguish all five case stages
  from report workflow states. Case fields cannot be supplied on citizen forms.
- `AdminReportLifecycleService::transitionCase()` reuses existing locked workflow
  transitions and records one stage audit per decision, with revision checks.
- `CaseTrackingService::project()` locks the parent for a consistent snapshot,
  merges real submission, old workflow stage histories, new stage audits and
  follow-ups, and returns separate owner/admin projections.
- New stage audits link their workflow history ID to avoid duplicate timeline
  entries. Historical review/needs-info entries never imply investigation.
- `ReportFollowUpService::submit()` serializes submissions on the same parent
  lock, checks ownership and terminal policy, and returns existing retry receipts.
- Requests enforce public explanation/private-note limits, UUID idempotency,
  10–10000 character text, a 64 KiB actual request cap and no attachment uploads.
- Existing controllers, middleware, policy, audit query and sensitive exception
  handling were extended. No new controller or stage-history table was needed.

Added migrations (additive, not applied to development):

- `2026_12_15_000100_add_case_stage_to_reports_table.php`
- `2026_12_15_000200_create_report_follow_ups_table.php`

Implemented routes:

- `GET /reports/{report:uuid}/tracking` — authenticated case owner, JSON.
- `POST /reports/{report:uuid}/follow-ups` — owner text follow-up, CSRF protected.
- `GET /admin/reports/{report:uuid}/tracking` — administrator projection.
- `POST /admin/reports/{report:uuid}/case-stage` — administrator stage update.

Backend contracts (session authentication; use `Accept: application/json` and the
ordinary CSRF token on POST):

- Citizen tracking returns `data.report_uuid`, `reference`, `report_status`,
  `case_stage`, `submitted_at`, `last_updated_at`, `can_submit_follow_up`,
  `follow_ups` and `timeline`. Reference numbers are display identifiers, never
  authorization credentials. Numeric IDs/references do not match UUID routes.
- Admin tracking adds `case_revision` and `allowed_case_stages`. Its stage
  entries include `administrator` and `private_notes`; citizen entries contain
  only the public explanation, previous/new stage and timestamp.
- Stage POST accepts `case_stage`, `explanation` (10–2000 characters), optional
  `private_notes` (at most 2000) and the required current `revision`. Success
  returns the admin tracking projection. Stale/invalid decisions return 422.
- Follow-up POST accepts `content` (10–10000 characters) and UUID
  `idempotency_key`; alternatively use the `Idempotency-Key` header. New receipts
  return 201, identical retries 200; the body is
  `data.{reference,created,follow_up:{uuid,content,submitted_at}}`.
  Conflicting retries/new terminal-case submissions return 409; invalid input
  returns 422; oversized requests return 413. Uploads/unsupported fields are
  rejected. Foreign keys and stage data always come from authorized server state.
- Timeline entries use `submission`, `case_stage_changed` and `follow_up` types.
  Sort order is real UTC timestamp, type rank (in that order), underlying numeric
  identity, then stable event ID as a tie-breaker. Original reports without a
  historical submission timestamp receive no invented submission event.

## FR backend status

| Requirement | Current status |
|---|---|
| FR-2.1 case stages | Backend complete and validated |
| FR-2.2 administrative updates | Backend complete and validated |
| FR-2.3 private account tracking | Backend complete and validated |
| FR-2.4 linked follow-ups | Text backend complete and validated; attachments deferred |
| FR-2.5 unified timeline | Backend complete and validated |

## Validation

Final combined result: **414 passed, 3332 assertions, zero failures/errors/skips**
in 25.53 seconds. This includes 79 new case/follow-up cases plus affected report,
admin, offline, evidence, publication and duplicate-detection compatibility tests.
This is an affected-suite run; the supplied 549-test baseline was not presented
as a newly executed full-suite result.

Exact combined command:

```powershell
php artisan test --compact tests/Feature/Cases tests/Feature/Reports tests/Feature/Admin tests/Feature/Evidence tests/Feature/OfflineWorkspaceTransferTest.php tests/Feature/OfflineSafetyCorrectionsTest.php tests/Feature/OfflineRecoveryTest.php tests/Feature/PublicReportPublicationServiceTest.php tests/Feature/PublicReportPageTest.php tests/Feature/PublicReportLocalizationTest.php tests/Feature/PublicReportDetailLocalizationTest.php tests/Feature/DuplicateDetection --log-junit review/case-lifecycle-follow-up/backend-final.xml
```

Scoped Pint formatted two files, then `php vendor/bin/pint --test` passed for
all 31 changed/new PHP files. PHP syntax checks passed for those same files.
`git diff --check` passed. Logs/JUnit remain locally under
`review/case-lifecycle-follow-up/` (Git-ignored).

Earlier focused checkpoints (overlapping runs, not additive unique totals):

- Existing lifecycle/verification/audit compatibility: 65 passed, 458 assertions.
- Follow-up endpoint/service: 31 passed, 200 assertions.
- Initial tracking + online/API/offline submission suite: 89 passed, 818 assertions.
- Stage-history link compatibility rerun: 38 passed, 174 assertions.
- Scoped Pint and PHP syntax checks passed for agent-owned changes.

The first focused attempts exposed one response-status wiring error and fixture
snapshot/envelope assumptions; these were corrected before the green runs above.
Later direct-service tests also reject Unicode-only/padded short explanations;
historical timeline and workflow/audit deduplication checks passed in the final run.
Tests use forced in-memory SQLite, synthetic accounts/reports and temporary
Evidence Vault storage. No production/development database reset, browser-data
clearing or established-key regeneration has been performed.

Concurrent-write protections use the existing report row lock, revision checks
and database uniqueness constraints. Tests exercise stale/repeated decisions,
locked-state rechecks and rollback; multi-connection MySQL lock scheduling was
not independently run. No new development migrations were applied.

## Changed implementation areas

- `app/Enums/CaseStage.php`, `app/Models/{Report,ReportFollowUp}.php` and the two
  additive migrations above.
- Existing `AdminReportLifecycleService`, `AdminReportStatusTransitionService`,
  `Reports/ReportService` and `AdminAuditLogQuery`; new `Reports/CaseTrackingService`
  and `Reports/ReportFollowUpService`.
- Existing report/admin controllers and `ReportPolicy`; new
  `Admin/CaseStageUpdateRequest` and `Reports/StoreReportFollowUpRequest`;
  citizen draft/create requests prohibit case-field spoofing.
- `routes/{web,report_web}.php`, sensitive exception handling and English/Bangla
  `cases.php`/admin audit translations.
- `tests/Feature/Cases/{CaseTrackingTest,ReportFollowUpTest}.php` and Received
  assertions in existing report web/API/offline transfer tests.

## Part 1 handoff (implemented during Part 2)

Part 1 intentionally contained no frontend. Its original handoff was:

1. Read this checkpoint and confirm the branch/diff; retain both migrations.
   Obtain separate approval before applying them to the development database
   through ordinary forward migrations. Preserve existing data and keys.
2. Add owner-only tracking/timeline presentation to existing My Reports/report
   details using `reports.tracking`; retain the existing report reference.
3. Add a text follow-up form using `reports.follow-ups.store`. Generate one UUID
   for a submission attempt and reuse it on uncertain retries. Respect
   `can_submit_follow_up`, terminal-case policy and server receipts.
4. Add admin tracking and stage controls in the existing report review interface.
   Read `allowed_case_stages` and `case_revision`; submit the visible explanation
   separately from private notes. Reload on stale revision errors. Keep existing
   verification and publication controls separate.
5. Use the new English/Bangla `cases` labels plus existing locale conventions.
   Render citizen text as escaped text and never copy admin-only fields into
   citizen views. Add browser/accessibility/localization checks for these flows.

Attachment integration is deferred: the existing report-bound Evidence Vault
cannot safely label attachments as follow-up-owned without more scoped design.
The complete text workflow is available; existing evidence upload, preview,
download and integrity policies/services remain unchanged.

Before any development migration, obtain the separately required approval.
No commit, push or merge is authorized.

## Current Phase A checkpoint — 16 December 2026

Implemented frontend:

- Submitted-only Track Case links on Dashboard, My Reports and report details;
  original offline controls and authorized Evidence Vault links retained.
- Dedicated owner-authorized `reports.case` (`GET /reports/{uuid}/case`) uses
  the existing case projection and a read-only `CasePresentation` helper.
- Overview, current five-stage value, separately labeled exceptional review
  status, plain explanation, real-history progress, chronological public
  timeline, text follow-up form and original evidence navigation.
- Existing admin report page now includes permitted stage radios, separate
  public explanation/private notes, confirmation, authorized history and linked
  follow-ups. Existing verification/publication/evidence workflows remain separate.
- Progressive JavaScript freezes in-flight input, prevents double clicks,
  preserves uncertain retry identity, waits for the real server receipt and
  refreshes authorized HTML. Stale updates retain notes while reloading progress.
  Without JavaScript, forms retain native validation and use server redirects
  with old input. Admin HTML submissions also require a confirmation checkbox.
- English/Bangla UI/client messages, localized application validation and dates,
  Bengali font fallbacks, focus indicators and 44px minimum new action targets.

Latest executed evidence (overlapping runs; do not add totals):

- Part 1 targeted backend: 414 passed / 3332 assertions (retained above).
- Initial Part 2 view run: 39 passed / 1 test-heading mismatch; heading assertion
  corrected and focused rerun passed (1 test / 23 assertions).
- First Chrome/Edge case run: 20/20 passed; no failures, skips or retries.
- Extended frontend/compatibility run: 41 passed / 3 unresolved at this checkpoint.
  One Chrome navigation failed with `ERR_NETWORK_IO_SUSPENDED`; two legacy PWA
  tests still inspect hardcoded shell-v10 although the baseline worker is v11.
  These are being investigated/corrected without changing the working worker.
- `npm.cmd run build` passed; latest bundle `app-BdmvfguQ.js`.
- Actual screenshot inspection: English citizen 375px and desktop 1280px,
  Bangla admin 375px. Screenshots retained in `review/case-lifecycle-follow-up/`.
  These checks do not yet establish the newly requested 360px/390px coverage.

Phase A final result: **34/34 Chrome/Edge checks passed** (2.2 minutes, exit 0),
including the corrected PWA assertion and previously suspended Chrome navigation.
`phase-a-laravel.xml`: **41 passed / 295 assertions** (3.07 seconds, exit 0).
Source/build includes the new required Bengali labels, actual 360/390/768/1280
responsive checks, real-history progress and safe logout/back-page clearing.
Screenshots actually inspected: citizen Bengali 360px, English 390px/1280px,
administrator Bengali 375px/768px. Earlier screenshots/runs are retained.

Phase B now in progress. Prepared: full online/offline HTTP lifecycle integration
test, security/privacy tests, independent MySQL procedure and sanitized exporter.
Exact next action: execute focused integration/security checks, finish any genuine
gaps, run one final full Laravel suite and final browser regression, then write
the compliance/security review and four sanitized artifacts against `576ccec`.

No development migrations/data writes, key changes, browser-data clearing, AI
configuration changes, commit, push or merge have been performed. New migrations
remain unapplied to development; text-only follow-ups remain the supported scope.

## Phase B checkpoint — 17 December 2026

Completed:

- Full online and authenticated offline HTTP lifecycle integration: **2 passed,
  636 assertions**, exit 0. Both originals start at Received, progress through
  verification/investigation/action/closure, retain their reference and incident
  fields, and retain one linked follow-up without publication or independent AI.
- Security-focused PHP: **5 passed, 80 assertions**, covering no-store, CSRF,
  foreign follow-up mutation denial, logout access and escaped/private output.
- Real Chrome/Edge full online UI workflow and security: **12/12 passed**,
  no failures/skips, 1.9 minutes, exit 0. Actual CacheStorage checks, cross-tab
  logout/back navigation, escaped text, reference guessing and lower-role writes
  were exercised. The closed citizen timeline screenshot was actually inspected.
- **One final full configured Laravel Unit/Feature run: 645 passed, 5295
  assertions, zero failures/errors/skips**, runner duration 57.38 seconds, exit 0.
  All focused Laravel figures overlap this full run; never add them together.
- Scoped Pint passed for 37 changed/new PHP files; PHP syntax passed for those
  files and JavaScript syntax for 6 changed/new modules/specs. Production build
  passed. English/Bangla key parity passed: 130 nonempty keys per language.
- Security review and independent MySQL concurrency procedure prepared. Actual
  MySQL concurrent scheduling was not run; no approved disposable schema/account
  was supplied. SQLite is not presented as proof of MySQL locking.

Source/security corrections during final review were limited to explicit
no-store for citizen case HTML, removal of private DOM on logout/pagehide,
server reauthorization on back-page restore and delayed-response epoch guards.
Related report details/My Reports/dashboard wrappers receive the same DOM guard.
The working service worker source and AI dependency configuration are unchanged
against `576ccec`; only its obsolete hardcoded-version test was corrected.

Final comprehensive Chrome/Edge result: **152 passed, zero failures/skips/retries**
in 11 files (76 Chrome, 76 Edge; 752.115 seconds runner duration, exit 0).
This contains 38 case-feature UI/security/workflow cases and 114 existing offline
regression cases. Earlier browser runs overlap; do not add them to 152.
There are no outstanding automated failures. All FR-2.1–FR-2.5 assessments are
PASS for implemented functionality and executed isolated tests; independent
MySQL scheduling and human acceptance remain explicit limitations.

Resume detail if interrupted: final browser run uses
`TU_CORRECTION_RUN=case-part3-all` and
`npx.cmd playwright test --config=playwright.corrections.config.js`.
Its retained stdout/result metadata are in `review/case-lifecycle-follow-up/`;
original JSON/JUnit are in `review/correction-artifacts/browser/case-part3-all/`.
Both browsers have passed the new case UI/security/full-workflow portion; the
remaining offline cases also finished successfully. Do not restart a completed
passing full Laravel/browser run. The local metadata helper is at
`review/case-lifecycle-follow-up/finalize-metadata.py`; the exporter is
`python scripts/export-case-lifecycle-review.py --generate`. Final review files:

- `review/CASE_LIFECYCLE_REVIEW_REPORT.md`
- `review/CASE_LIFECYCLE_UPDATED_SOURCE.md`
- `review/CASE_LIFECYCLE_GIT_DIFF.txt`
- `review/CASE_LIFECYCLE_TEST_RESULTS.txt`

Exports compare against `576ccec`, include relevant untracked sources and omit
environment contents, credentials, private records/evidence, database dumps,
dependencies and generated build outputs. Original test evidence is preserved.
The export selection safety check passed (59 changed/new files, 68 complete
source files). Exact next action after export verification: **stop and await
independent manual testing**; no new module, migrations or Git publication.

## Exact migration requirements (not executed)

On a separately approved target with baseline schema already installed, apply
these forward migrations in order through the ordinary deployment process:

```powershell
php artisan migrate --path=database/migrations/2026_12_15_000100_add_case_stage_to_reports_table.php
php artisan migrate --path=database/migrations/2026_12_15_000200_create_report_follow_ups_table.php
```

The first adds nullable `case_stage` and a zero-default version counter; it does
not backfill states or invent history. The second adds linked text follow-ups and
the retry uniqueness constraint. Preserve all original records, APP_KEY, recovery
material and evidence. These commands were **not** run against development.

## Independent manual testing procedure

Use fictional records/accounts on an approved test environment after its approved
forward migration step. Do not use or alter existing private reports for testing.

1. Sign in as a fictional citizen. Create one draft and submit a separate report.
   Verify only the submitted report has Track Case on Dashboard, My Reports and
   report details. Check its original reference and Received stage.
2. Switch EN/বাংলা. Check stage labels, explanations, buttons, dates, empty states
   and validation while original report text remains in its original language.
   Inspect 360px, 390px, 768px and desktop; use keyboard Tab/Enter/Escape.
3. As an administrator, start the existing verification review, then verify the
   report. Confirm the citizen sees Verified. Start investigation with a public
   explanation and distinct private notes; cancel once, then confirm.
4. As the owner, read the public explanation and add supporting text. Try a short
   input, then a valid input and repeated click. Require server confirmation and
   one linked timeline entry. No new report or public summary should appear.
5. Simulate a lost response/temporary connection failure on the test environment.
   Text and retry identity should remain; retry the same information and confirm
   exactly one saved follow-up. Reload stale admin progress and verify typed
   explanation/private notes survive before the next permitted decision.
6. As an administrator, read the linked information, record Action Taken and
   Closed. Confirm the citizen's six chronological events and unchanged reference.
   New follow-up input must be unavailable for closed/rejected cases.
7. Check original evidence navigation/authorized preview and integrity. Follow-up
   uploads are unsupported; no attachment control should be offered by that form.
8. Sign in as a different citizen and try the case UUID/reference; deny access.
   Check citizen/public HTML and JSON contain no private reviewer notes. Log out
   in another tab and use Back: private case content must not reappear.
9. Follow `MYSQL_CONCURRENCY_TESTING.md` only after separate approval for a fresh
   disposable MySQL schema/account. It remains an independent unexecuted check.

Stop after final review export. No new module, commit, push or merge is authorized.
