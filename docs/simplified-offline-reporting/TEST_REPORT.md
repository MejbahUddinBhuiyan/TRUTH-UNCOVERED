# Correction test evidence

Updated: 14 December 2026 (Asia/Dhaka). Branch:
`feature/simplified-offline-reporting`. Baseline: `module-2`,
`10e849b085fe968485d99b3f2922838862f56001`.

Use the correction-session evidence as the authoritative executed result. Earlier
implementation-session counts describe an older revision and are superseded for
assessment of these corrections. This document intentionally does not duplicate
changing runner totals or claim unexecuted tests passed.

## Retained reports and artifacts

- [FINAL_TARGETED_CORRECTION.md](FINAL_TARGETED_CORRECTION.md): final enrollment,
  authentication, notification and pending-status correction; exact current test
  results, limitations and full-profile manual retest procedure.

- [SIMPLIFIED_OFFLINE_CORRECTION_REPORT.md](../../review/SIMPLIFIED_OFFLINE_CORRECTION_REPORT.md):
  all finding IDs, current status, source references, coverage and limitations.
- [SIMPLIFIED_OFFLINE_TEST_RESULTS.txt](../../review/SIMPLIFIED_OFFLINE_TEST_RESULTS.txt):
  exact newly executed commands, pass/fail/skip counts, exit codes and retained
  sanitized evidence, including production build and quality results.
- [SIMPLIFIED_OFFLINE_UPDATED_SOURCE.md](../../review/SIMPLIFIED_OFFLINE_UPDATED_SOURCE.md):
  complete current relevant source, tests, migration and dependencies.
- [SIMPLIFIED_OFFLINE_UPDATED_DIFF.txt](../../review/SIMPLIFIED_OFFLINE_UPDATED_DIFF.txt):
  complete changed-file manifest, tracked baseline diff and untracked additive
  patches.

Unique per-run logs, JUnit XML, Playwright JSON and command/result metadata are
retained under `review/correction-artifacts/`. Interim failure evidence is kept;
a later successful run does not overwrite it. Do not infer a runtime pass solely
from source inspection, this document or a prepared test file.

## Targeted scope and remaining independent work

Focused coverage includes durable recovery/ownership/key faults, report/evidence
backend safety, startup and authentication transitions, two-tab synchronization,
rejected attachment correction, corrupt-record isolation, updates and the ordinary
online-form bridge. Consult each retained artifact for the tests actually run.
Laravel feature tests use isolated SQLite; browser tests use isolated synthetic
runtimes and fictional data. They do not mutate existing reports or establish
MySQL transaction behavior.

The opt-in two-process MySQL race test is in
`tests/Integration/EvidenceDeletionRaceMySqlTest.php`. The user-supplied baseline
records a real MariaDB pass with 12 assertions before this final correction.
This final session does not rerun it or count it as newly executed evidence.
Its guard requires a disposable schema; setup is in
[BACKEND_CORRECTIONS.md](BACKEND_CORRECTIONS.md).

No full Laravel suite, full Python/model suite, model download or new ZIP is part
of this correction task. Broader cross-feature, live AI/queue, browser/device and
operational regression remains independent work. Manual review steps are in
[MANUAL_TESTING.md](MANUAL_TESTING.md). Provisional-key loss and ambiguous older
email-only workspaces retain the limits in [RECOVERY_POLICY.md](RECOVERY_POLICY.md).
These artifacts do not claim production readiness.
