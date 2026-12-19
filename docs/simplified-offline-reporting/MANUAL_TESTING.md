# Manual testing after corrections

Use dedicated synthetic citizens A and B, fictional evidence and a disposable
browser profile/test database. Preserve real accounts, reports, IndexedDB records,
environment values and established keys. Never use destructive migration/reset or
key regeneration as a test shortcut. These are independent review steps, not
claims that each scenario was executed.

## Prepare and preserve the ordinary workflow

1. Complete the additive migration/setup described in [README.md](README.md) in the
   isolated test environment. Use Laravel at `http://127.0.0.1:1366`, FastAPI at
   port 8001 when already prepared, and `php artisan queue:work --timeout=80`.
2. Visit online, install public offline assets and sign in as A. Exercise normal
   login/registration, online draft/submit, My Reports and the separate Evidence
   Vault. Explicit submissions must retain the existing lifecycle/duplicate checks;
   nothing should automatically publish or approve a report.
   For the new-report enrollment scenario below, use a separate A fixture with
   zero prior reports: ordinary login alone must prepare offline recovery.
3. Repeat citizen tasks in English and Bangla, with keyboard-only navigation and
   a narrow mobile viewport. Verify localized page titles/labels, associated field
   errors, correct `aria-invalid`, first-invalid focus and focus on form changes.

## Safe startup and authentication transitions

1. In the disposable profile, simulate missing/denied/stalled IndexedDB and delayed
   or rejected optional database enumeration. Credential controls must remain
   guarded/disabled until essential initialization, with no password-bearing GET
   navigation. The direct legacy route must remain usable despite enumeration
   failure. Do not alter real browser storage.
2. In a never-enrolled disposable browser profile with public assets already
   installed, make Laravel unreachable, enter only A's intended email and prepare/save a
   fictional report. Expect pending verification and no password request. Keep the
   provisional page open; reconnect and complete that page's normal credential
   login to bind its live key. A matching session created only in another tab
   must not claim this unauthenticated workspace.
   Expect an explicit durable-recovery warning before saving and a leave-page
   warning even after the unbound report has been saved. In another disposable
   copy of this scenario, close the page before login, reopen and authenticate:
   the historical ciphertext must stay byte-for-byte intact and inaccessible.
   Do not describe it as recoverable or overwrite it with a newly created key.
3. Delay a failed online login response while entering new report text/selecting
   evidence. Verify the eventual failure preserves all input and clears temporary
   credentials. Authenticate correctly and resume with the same input.
4. While A has unsaved input, sign in as B in a second tab. A's UI/key access and
   credentials must be revoked promptly, old sync aborted and A's input retained
   only for A. B must neither see nor upload it. Return through normal A login and
   verify recovery. Repeat logout and administrator-session boundaries.
5. Use a distinctive fictional password marker. Inspect storage, URLs, broadcasts,
   sync requests and captured test logs; it must not occur there. Context/CSRF and
   authenticated/private responses must not appear in service worker caches.
6. Reconnect as a guest: the visible email/password form must ask you to sign in,
   never to sign out. Test same-account valid session (no extra password), expired
   session (login required), wrong authenticated account (sign out then use A),
   failed password (input/evidence retained) and revoked offline access (unavailable
   account guidance). Successful authentication clears obsolete login errors only;
   unrelated notifications stay. Repeat reachability polling and ensure the same
   unchanged error does not generate repeated toasts.

## Offline persistence, intent and ownership

1. Run this exact scenario separately in Chrome and Edge, using a dedicated
   persistent browser profile and isolated database/key fixtures. Record A's
   starting report/evidence counts. Sign in normally as A, without creating an
   online report, and wait for the device-prepared message. Sign out using the
   visible sign-out control. Disconnect the server/network and open
   `/offline-report.html` on the same `http://127.0.0.1:1366` origin.
2. Enter A's account email without a password. Create a completely new fictional
   report with one supported evidence file, choose Submit Report and confirm.
   Expect saved locally/queued status and no submitted reference. Close every
   window of that dedicated browser profile and exit its browser process. This
   must be a real shutdown; a page reload or new tab is not equivalent.
3. Start the same browser again with exactly the same profile directory. Reopen
   the offline workspace, reconnect and authenticate normally as A. Observe
   awaiting authentication, synchronizing, then submitted with a real reference.
   My Reports must contain exactly one additional submitted report and exactly
   one additional evidence item, matching the queued UUID and real server receipt.
   Reopen another tab, refresh and reconnect again: the counts/reference must stay
   unchanged. A successful acknowledgment clears obsolete sync errors only.
4. Repeat steps 1–3 using Save as Draft instead. Expect exactly one additional
   draft and evidence item, synchronized-draft status and no submitted reference.
   The saved draft must never be submitted automatically. Compare the visible
   verified-account pending count with the exact isolated pending records, and
   check the dashboard/My Reports recovery link. As B, the indicator must neither
   count A's records nor expose A's report title or evidence.
5. Reload a previously bound version 2 workspace, reconnect and log in as A.
   Verify content recovery. While offline after key loss it stays locked. Separately
   close an unbound provisional workspace: preserve its ciphertext but do not
   promise email-only recovery. Ambiguous older version 1 workspaces stay locked.
6. In isolated synthetic ownership tests, verify email change keeps A's durable
   identity; account revocation rejects recovery/sync; deleting synthetic A then
   registering the same email cannot recover A's reports. Never copy account UUIDs
   between accounts or delete real users for this test.
7. With an encrypted A report pending, choose Forget device enrollment and confirm.
   Verify pending ciphertext is unchanged. Poll, close/reopen and sign out: device
   preparation must not reappear automatically. A new offline report must receive
   the provisional warning. Sign in as A, explicitly choose Prepare this device
   for offline reports and confirm the prepared message. A's earlier pending
   records must still recover only through A. No passwords or content keys may
   appear in persistent storage during any step.
8. Simulate missing/empty/corrupt/mismatched recovery files only at disposable test
   paths. Requests must fail closed without replacement provisioning. Verify stale
   public-key cache behavior and restoration using the original consistent test
   key/APP_KEY/registry. Never rotate established keys.

## Concurrency, evidence repair and interrupted POSTs

1. Open two A tabs. Delay the first metadata sync response, save newer local text
   in the other tab, then release the response. The newest text must remain and
   reach one server report. Exercise owned version conflict recovery and fresh
   confirmation rather than repeating an invalid expected version.
2. After metadata succeeds, reject the first synthetic attachment server-side
   before acceptance. Choose Edit report; replace/remove it, save and confirm
   submission again. Authoritative state must permit this repair. After evidence
   acceptance, existing manifest freeze rules must hold and text edits retain IDs.
3. Lose an upload response after server commit. Authoritative state must recognize
   accepted evidence and avoid duplicate uploads or unauthorized manifest changes.
4. Lose the response after an ordinary online report POST, including after a
   successful preflight. Form input must remain or be saved encrypted with the same
   client UUID. Reconnection must reuse an exact owned submission receipt without
   another report. Divergent content must remain preserved as a conflict.
5. Interrupt sync or return temporary 429/5xx. Verify bounded retries and no
   cleanup without acknowledgement. Place one corrupted fictional record beside a
   healthy one; preserve corrupted ciphertext, display recovery guidance and let
   the healthy record continue.
6. Verify deletion-before-submit blocks required-evidence submission and stale
   draft authorization cannot delete after submission. Execute the prepared true
   two-process MySQL race only against a fresh disposable schema as described in
   [BACKEND_CORRECTIONS.md](BACKEND_CORRECTIONS.md). SQLite results alone do not
   establish MySQL locking behavior.

## Legacy, storage and update boundaries

1. With a synthetic legacy account vault, log out, log in normally as the same
   numeric account and open `/offline-legacy.html`. The existing passphrase must
   recover its drafts/evidence. Another account must not open that vault even if
   localStorage remembers its owner. Test enumeration denied/unsupported as well.
2. Test quota exhaustion/unsupported Web Crypto in a disposable profile. Failed
   saving must remain visible, preserve input and avoid false success or deletion.
3. Install a waiting service worker while one tab has unsaved input. Verify update
   state persists, cross-tab activation is deferred, sync pauses and save-and-reload
   guidance preserves the form/IndexedDB. After a controller change, old code must
   not resume incompatible sync until safely reloaded.
4. Inspect caches after citizen/admin pages, evidence and identity-document access:
   only explicit public assets may be present. Unrelated offline admin navigation
   must show generic fallback. A first uncached visit cannot promise offline use;
   closed-browser delivery resumes only after reopening/authentication.

Full cross-feature, real-device, AI/queue and wider browser regression remains an
independent phase. Retain sanitized command logs and machine-readable artifacts;
do not treat this checklist as executed evidence.
