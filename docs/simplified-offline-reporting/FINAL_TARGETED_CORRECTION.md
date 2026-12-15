# Final targeted offline correction — 14 December 2026

Work remains uncommitted on `feature/simplified-offline-reporting`. This corrects
the existing feature; the legacy vault and report/evidence lifecycle are retained.

## Root causes and correction

- A provisional schema-version-2 workspace with `accountId: null` kept its only
  AES key in page memory. Closing that page lost the key. An earlier ordinary
  authenticated citizen visit now prepares this browser profile to encrypt new
  account-bound reports offline, without a previous report or extra passphrase.
- Reconnection could leave the editor visible and authentication paused without
  exposing the login form. Verified server context now drives guest, expired,
  matching-account, wrong-account and revoked-access states. Matching sessions
  synchronize without another login; unbound live authors still need their own
  credential verification. Failed credentials or an accidentally changed login
  email preserve report text and selected evidence.
- Optional IndexedDB preparation initially delayed credential availability when
  browser storage stalled. Reachability/authentication verification now starts
  independently, after the form's fail-closed handlers are installed.
- Persistent error notifications outlived their operations. Authentication and
  synchronization notices now have separate scopes and synchronization errors
  carry report IDs. Success clears obsolete errors for that operation, preserves
  unrelated notices, and polling does not repeatedly announce the same error.
- Pending state was too implicit. The workspace shows local/queued/authentication/
  synchronization/failure/acknowledged draft/submitted-reference states, and the
  dashboard and My Reports link to recovery. Counts use verified account UUIDs or
  handles already available to the current page; guest/reopened profiles receive
  an authentication prompt rather than another account's count. Logout masks the
  prior count immediately.

## Security design and behavior

The authenticated, CSRF-protected enrollment endpoint issues a Laravel
integrity-protected proof containing purpose, durable `offline_account_id`,
recovery-key identity and timestamps. Browser configuration contains only this
write-only proof, the public key, those public claims and a supplemental email
hash. No password, report plaintext, raw AES key or recovery private key is
persisted. Enrollment never supplies authentication, reading, recovery or upload.

Each new enrolled workspace wraps a random AES key in an RSA envelope containing
version 3, workspace UUID, durable account UUID and the proof hash. Recovery
requires the live original citizen session and validates both the envelope and
proof server-side. Email equality cannot transfer ownership. Deletion and
re-registration, different accounts, proof tampering and revoked access fail
closed; an email change retains the durable owner. Existing bound v2 workspaces
continue using their established recovery checks.

Enrollment permits new preparation for 90 days. Expiry stops new enrolled
preparation in the normal client; it does not strand already encrypted pending
work. A client clock is not a security authority, and a public encryption key
cannot cryptographically prevent someone from constructing ciphertext after
expiry. Every recovery/upload still requires current account authorization.
Remote revocation is enforced on reconnection; an offline client cannot discover
it earlier. Known revocation removes the device's cached preparation capability.

Logout clears authenticated context and decrypted workspace keys. Future offline
creation uses the retained write-only enrollment, never a fabricated or stale
authenticated context. Forget device enrollment opts out of automatic enrollment
and keeps pending encrypted records and their per-workspace proofs. New offline
reports then use the warned provisional flow until explicit online re-enrollment.
New reports cannot reuse an old unlocked workspace to bypass this choice.

Never-enrolled users see an explicit prior-online-login requirement and warnings
that provisional reports cannot survive loss of their live page key. Saved unbound
reports trigger beforeunload protection. Historical unbound/email-only ciphertext
is preserved byte-for-byte and cannot be recovered if its key was lost. The
ordinary online form refuses an unbound offline fallback and keeps its input.

Final submission intent, stable client UUIDs, cross-tab leases, authoritative
acknowledgments, encrypted evidence, account/key registries, service-worker update
barriers and the previous ownership/evidence corrections remain in use. Saved
drafts synchronize as drafts. A submitted message and reference require the
server's actual submission acknowledgment.

## Changed files

The final pass changes the recovery service/controller/routes, citizen login JSON
context and offline configuration; `simple-storage.js`, `simple.js`,
`simple-sync.js`, `online-bridge.js`, `simple-view.js`, `simple-i18n.js` and
`notifications.js`; offline public shells/SW v10; dashboard/My Reports plus their
shared recovery partial; targeted recovery/browser tests, the isolated test router
and harness watcher exclusions; and documentation/review export wording.
`session.js`, `pwa.js`, the workspace service and other required dependencies were
inspected; their earlier corrections are retained. The sanitized source/diff
exports contain the complete changed-file manifest, including pre-existing dirty
feature work.

## Verification

Final targeted backend command:

```powershell
php artisan test --compact tests/Feature/OfflineRecoveryTest.php tests/Feature/OfflineReauthenticationTest.php tests/Feature/OfflineSafetyCorrectionsTest.php tests/Feature/OfflineWorkspaceTest.php tests/Feature/OfflineWorkspaceTransferTest.php tests/Feature/CitizenAuthenticationTest.php --log-junit=review/correction-artifacts/final-enrollment-backend/junit.xml
```

Result: **80 passed, 696 assertions, 0 failed, 0 skipped**. Isolated SQLite and
synthetic recovery keys only. Scoped Pint passed. An initial new-test assertion
called an unavailable PHPUnit method (1 failed/69 passed); the assertion was
corrected and reruns passed. Historical attempts remain recorded separately.

Final browser results: **100 distinct passing cases — 50 Chrome and 50 Edge;
0 failed, 0 skipped**. This is 18 enrollment cases plus 82 existing/bridge
regressions. A further focused final run passed 8 cases (not added to the unique
total), including real browser closure/reopen, revoked UI authentication and both
safe online-form refusal paths. The actual persistent browser process was closed,
asserted disconnected and relaunched with the same isolated profile before login.

Executed browser commands (the exact isolated runtime/environment assignments
are retained with each command in the artifact metadata):

```powershell
npx.cmd playwright test tests/E2E/offline-enrollment.spec.js --config=playwright.corrections.config.js --max-failures=1
npx.cmd playwright test tests/E2E/offline-baseline.spec.js tests/E2E/offline-client-corrections.spec.js tests/E2E/offline-storage-corrections.spec.js tests/E2E/offline-ui-polish.spec.js tests/E2E/pwa-foundation.spec.js tests/E2E/simplified-offline.spec.js --config=playwright.corrections.config.js --max-failures=1
```

These runs used `TU_CORRECTION_SKIP_SERVERS=1` with separately managed, guarded
fixture servers after the Windows helper-teardown issue. Final source checks:
**29 JS/MJS syntax checks, scoped Pint for 7 PHP files, `npm.cmd run build`,
18 exact source/public-module SHA256 matches, and `git diff --check` passed**.

Exact commands, attempts and machine results are retained under
`review/correction-artifacts/final-enrollment-*` and
`review/correction-artifacts/browser/final-enrollment-*` and exported in
`review/SIMPLIFIED_OFFLINE_TEST_RESULTS.txt`.

The first existing-browser regression attempt stopped at the stalled-IndexedDB
credential test: 4 passed, 1 failed and 73 did not run. This exposed the startup
delay described above; its focused and final reruns are recorded separately.
The next attempt stopped with 38 passed, 1 failed and 39 did not run: its outage
fixture interrupted connectivity before authenticated enrollment had completed.
The safe fallback preserved input and refused storage. That fixture now waits for
the real server-issued capability; two additional refusal cases explicitly verify
that never-enrolled/forgotten devices retain their form with no report or workspace
created. Focused Chrome/Edge reruns passed.

Early persistent-profile attempts were interrupted during fixture setup (one bad
login-button locator, a Vite watcher `EBUSY`, and timeouts with deep Windows
profile paths). Their final totals were unavailable and are not invented.
Short, unique isolated profile paths and excluding runtime files from Vite's
watcher resolved setup. A successful two-browser diagnostic then needed verified
test-helper shutdown to finish its reporter; later runs manage the guarded
helpers separately. These fixture/cleanup interventions are recorded separately
from test failures, and no personal browser or development server was stopped.
The initial sandboxed build was denied directory access before compilation;
approved build retries passed.

User-supplied pre-correction baseline: 541 Laravel tests/3507 assertions, a real
MariaDB concurrency test/12 assertions, 78 Chrome/Edge tests and production build
passed. This final session does not claim those as newly executed results and does
not rerun expensive unrelated full suites or the disposable MariaDB concurrency
test.

## Migration, limits and manual retest

No new migration. The existing additive
`2026_12_13_000100_add_durable_offline_account_identity.php` remains a deployment
prerequisite. No migration was applied to development. Preserve the established
APP_KEY, recovery private key, evidence keys and identity/key registries.

Use a dedicated test browser profile and fictional account/evidence on the same
origin; do not clear existing browser data or manipulate real development records.

1. In Chrome, log in normally and visit the dashboard without creating any report.
   Open recovery and confirm device preparation. Sign out normally.
2. Disconnect. Enter the enrolled email, prepare a **new** complete report, attach
   one fictional PDF and confirm Submit. Verify saved locally/queued, one pending
   item and no submitted reference. Record its client UUID in test diagnostics.
3. Exit **all** windows and the browser process. Reopen the same profile and origin
   while offline. The encrypted record remains, but its content is unavailable
   before authentication. A reload alone is not this test.
4. Reconnect. Verify the accessible email/password form. Try a wrong password and
   confirm ciphertext/evidence remain; retry with the original account. Confirm
   automatic synchronization, an authoritative reference, pending count zero,
   exactly one new server report and one evidence item for the original UUID.
   Reopen/reconnect twice and verify those counts do not increase.
5. Repeat with Save as Draft: exactly one server draft and its evidence appear;
   it must not become submitted. Verify the dashboard/My Reports recovery route.
6. In isolated fixtures, try a different account, recreated email and revoked
   account: no recovery/upload or other-owner pending count. An email change for
   the same durable account must recover. Check stale errors disappear after
   success, unrelated notices remain, and repeated checks add no repeated toast.
7. Forget enrollment with a pending report: ciphertext remains and its original
   authenticated account can still recover it. A new offline report receives the
   provisional warning. Never-enrolled provisional saves warn before closing;
   after loss of that page, historical ciphertext stays untouched and unavailable.
8. Repeat in Edge and switch English/Bangla. Review focus, visible labels, status
   announcements and warnings. See `MANUAL_TESTING.md` for the longer checklist.

Browser storage eviction/profile loss and missing original server recovery
material can still lose access. Synchronization requires an open/reopened app and
real authentication; closed-browser delivery is not promised. Live human bilingual
and operational restore checks remain manual work. No implementation or targeted
test blocker remains. No commit, push or merge was performed.
