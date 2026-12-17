# Case lifecycle final integration and security review

Review date: 17 December 2026. Branch: `feature/case-lifecycle-follow-up`.
Comparison baseline: `576ccec`. Existing offline implementation is part of that
baseline, not a newly implemented case-lifecycle subsystem.

## SRS assessment

| Requirement | Assessment | Executed support |
|---|---|---|
| FR-2.1 five case stages | PASS | Separate `CaseStage`, shared online/offline Received initialization, actual five-stage HTTP chains and Chrome/Edge online workflow. Existing eight report workflow states remain intact. |
| FR-2.2 administrative updates | PASS | Administrator middleware/service guards, explanation validation, case revision checks, shared parent row lock, atomic workflow/history/audit writes; transition, stale, rollback and full-chain tests. |
| FR-2.3 authorized tracking | PASS | UUID routes plus owner policy, explicit private projections, IDOR/reference guessing tests, authenticated HTML/JSON, no-store response checks and logout/back-page browser tests. |
| FR-2.4 linked follow-ups | PASS | Text child records, owner identity from locked server state, unique retry constraint, identical/conflicting retry tests, terminal-case policy, unchanged parent/AI/publication assertions. |
| FR-2.5 chronological history | PASS | Original submission, real historical workflow stage rows, linked new audit events and follow-ups; real timestamp ordering, deterministic ties, no duplicate or invented investigation events, private-note exclusion tests. |

These assessments concern the implemented functionality and executed isolated
tests. Actual MySQL multi-connection lock scheduling has **not** been tested.
See `MYSQL_CONCURRENCY_TESTING.md`; SQLite is not used as proof of MySQL locking.

## Authorization and writes

- The ordinary session, citizen/admin middleware and `ReportPolicy` are reused.
  A reference or UUID identifies a record but does not grant access.
- Citizens cannot call admin stage endpoints or view another owner's case.
  There are no follow-up edit/delete routes; foreign follow-up mutation attempts
  return 404 and leave the original record intact.
- Stage updates and follow-ups lock the original report before checking current
  state. Required case revisions reject stale/repeated stage decisions. A unique
  `(report_id, user_id, idempotency_key)` constraint complements the parent lock.
- Follow-up retries return an existing identical receipt even after closure;
  different text under the same retry identity conflicts. New closed/rejected
  submissions are rejected. No parent save/touch occurs for follow-ups.
- Stage explanations and optional private notes have separate fields. Actual
  administrator identity and time are recorded in the existing audit store.
  Audit failure rolls back the stage, workflow, version and related history.

## Privacy, output and browser behavior

- Citizen case projections explicitly list permitted fields; administrator
  identities and private notes are omitted. Existing report API/HTML and public
  directory checks also exclude private reviewer notes.
- Blade escapes written content. JavaScript uses text nodes for feedback and
  confirmations; server-rendered authorized HTML is used for refreshed history.
  Executed XSS tests cover citizen text, public explanations and private notes.
- Citizen case HTML and case JSON use `private, no-store`; the existing admin
  middleware already applies no-store. Case DOM is removed on logout/pagehide.
  Browser back/forward restoration requires fresh authorized server HTML.
  Epoch checks prevent a delayed save/refresh response restoring data after logout.
  The same clearing applies to report details, My Reports and dashboard wrappers.
- Actual Chrome/Edge service-worker tests inspect CacheStorage and verify no
  private case HTML, JSON, follow-up response or private content was cached.
  The worker still caches only approved public assets. Its source is unchanged.
- Ordinary CSRF protection remains active. Focused tests force real middleware
  rejection before stage/follow-up writes. Unsupported fields/uploads and requests
  over 64 KiB are rejected, including dishonest request-size headers.

## Original report, evidence, AI and publication

Follow-ups create child records, not reports. Stage-only updates do not change
incident content. Full-chain tests verify the original reference and incident
fields, one original report and one linked follow-up, timestamps/explanations,
admin review access and the final closed timeline. Both ordinary online submission
and existing authenticated offline sync enter the same Received case lifecycle.

The Evidence Vault policies, services, stored bytes and integrity scheme remain
unchanged. Tests exercise authorized evidence navigation and preserved ciphertext
and integrity. Follow-up attachments are deliberately unsupported; citizens retain
access to the original report's evidence without treating it as follow-up uploads.

Case changes do not call publication approval or public-summary synchronization.
Tests verify no automatic public case creation/change and private text exclusion.
Follow-ups never save an independent incident or trigger the report AI observer;
the existing duplicate-detection pipeline regressions remain in the full suite.
No AI model, dependency configuration or environment was changed.

## Verification status

- Phase A: 41 focused Laravel tests / 295 assertions and 34/34 Chrome/Edge checks.
- Full configured Laravel Unit/Feature suite: **645 passed / 5295 assertions**,
  zero failures/errors/skips; runner duration 57.38 seconds, exit 0.
- Focused Phase B browser security/full online workflow: **12/12 passed**,
  zero failures/skips; 1.9 minutes, exit 0.
- Full online and offline HTTP case chains: **2 passed / 636 assertions**;
  security-focused PHP checks: **5 passed / 80 assertions**. These overlap the
  full Laravel suite and must not be added to its count.
- Final comprehensive Chrome/Edge regression: **152/152 passed**, zero failures,
  skips or retries (76 per browser; 38 case-feature and 114 existing offline
  checks). Runner duration 752.115 seconds, exit 0. Earlier runs overlap this
  result and are not added to its total.
- Scoped Pint passed; syntax checks passed for 37 PHP and 6 JavaScript files;
  the final production build passed. Retained runner evidence stays under `review/`.

## Deployment and independent testing limits

No development migrations, data resets, key changes, browser-data deletion,
dependency changes, commit, push or merge were performed. The two additive
migrations remain unapplied to development. Existing deployments require them
through a separately approved forward-migration step before using this feature.

The independent manual procedure is in `PROGRESS.md`. Real human accessibility
testing and real MySQL concurrent lock scheduling remain independent checks;
automated browser and inspected screenshots do not substitute for them.
