# Final UI cleanup and Windows dependencies

15 December 2026. Work remains uncommitted on
`feature/simplified-offline-reporting`.

The normal citizen interface no longer offers the legacy Offline Reporting Vault
or its "Recover earlier saved drafts" link. The simplified client no longer
enumerates that legacy database. Historical encrypted records remain intact;
the separate `/offline-legacy.html` recovery page still uses its established
authentication and passphrase mechanism. The actual encrypted Evidence Vault
continues to use its existing routes and services.

Historical unbound records with a lost page key receive an English/Bangla notice
that signing in cannot recover that key. Recovery request errors receive a
separate retry notice. Genuine authentication failures retain the ordinary login
flow. Corrupt reports have an individual unreadable-record message. Historical
and temporary recovery notices appear separately from current synchronization
status, allowing healthy reports to synchronize and new reports to be created.
No encryption, recovery protocol, backend or persisted-data format changed.

Pending status uses localized sentences for zero, one and multiple reports,
including Bangla numerals. Unknown counts continue to require authentication
without exposing another account's records.

`ai-service/requirements.txt` now includes
`regex==2026.11.9; sys_platform == "win32"`. Other dependency requirements and
installed packages were preserved. From `ai-service`, the targeted installation
command is:

```powershell
.\.venv\Scripts\python.exe -m pip install --no-deps "regex==2026.11.9"
.\.venv\Scripts\python.exe -m pip check
```

See the AI service README for context. Windows security stays enabled.

## Validation

Executed checks:

- Affected Laravel synchronization, recovery, authentication and Evidence Vault
  tests: **97 passed, 838 assertions**. A scoped UI-file rerun passed **6 tests,
  54 assertions**; these overlap the 97 and are not additional unique tests.
- `npm.cmd run build`: passed against the final application source.
- Existing AI virtualenv: `pip check` passed and `regex` 2026.11.9 imported.
- JavaScript/exporter syntax and `git diff --check`: passed.
- Chrome/Edge: **114 distinct cases passed on their final runs** (57 Chrome,
  57 Edge; the original 100 plus 14 new cases). The fresh corrected run passed
  **22/22**, including the affected setup cases and six legacy harness cases.
  Totals use each project/test's latest result; overlapping reruns are not added.

The initial 108-case browser run retained 98 passes and 10 failures: eight new
fixture errors (missing normalized reachability and an overbroad snapshot
comparison) and two test API-login session races. The fixture errors were
corrected; the login helper now leaves the active coordinator and verifies the
shared authenticated session before reopening the shell. Original ciphertext and
exact server acknowledgement assertions remain intact. Initial and corrected
results are retained separately under `review/correction-artifacts/browser/`.

The supplied 548-test Laravel baseline, 100-case Chrome/Edge baseline and live
AI/offline recovery results are prior evidence, not new runs from this cleanup.

The existing AI virtualenv passed `pip check` ("No broken requirements found")
and imported `regex` 2026.11.9. Sandbox attempts reported an unavailable Python
3.12 interpreter; the same read-only checks succeeded outside the sandbox.
No interpreter or package installation was performed.

## Changed files in this cleanup

The following list describes this cleanup. The sanitized source/diff export is
cumulative against `module-2` and also includes the branch's pre-existing
uncommitted simplified-reporting implementation.

- `resources/js/offline/simple.js`
- `resources/js/offline/simple-view.js`
- `resources/js/offline/simple-i18n.js`
- `resources/views/reports/partials/_offline-recovery.blade.php`
- `ai-service/requirements.txt`
- `ai-service/README.md`
- `tests/Feature/OfflineWorkspaceTest.php`
- `tests/E2E/final-ui-cleanup.spec.js`
- `tests/E2E/offline-client-corrections.spec.js`
- `tests/E2E/offline-enrollment.spec.js`
- `docs/simplified-offline-reporting/FINAL_UI_CLEANUP.md`
- `docs/simplified-offline-reporting/README.md`
- `docs/simplified-offline-reporting/CHANGELOG.md`
- `scripts/export-simplified-corrections.py` (two explicit AI source files added
  to its allowlist and an optional per-session summary).

Stored reports, evidence, IndexedDB and established encryption keys were not
modified. Tests use disposable browser contexts, a dedicated SQLite database
and test-only storage; Laravel feature tests use in-memory SQLite. There was no
commit, push, merge, database reset or security configuration change.
