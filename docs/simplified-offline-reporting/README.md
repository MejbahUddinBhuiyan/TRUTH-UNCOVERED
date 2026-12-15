# Simplified offline reporting

Citizens can prepare reports in English or Bangla when Laravel is unreachable.
The ordinary path remains **Login → Create Report → Save Draft or Submit →
Reconnection → Authentication → Automatic Synchronization → My Reports**.
New reports require no separate vault, vault passphrase, guest association,
synchronization authorization screen or mandatory Sync Now button. The separate
Encrypted Evidence Vault remains available for ordinary report evidence.
Legacy recovery is available only through its separate recovery page; it is not
offered in normal reporting navigation. See [FINAL_UI_CLEANUP.md](FINAL_UI_CLEANUP.md)
for the final UI and Windows dependency corrections and their validation.

## Citizen workflow

1. Visit online and sign in normally as a citizen in the browser profile you will
   use offline. This prepares public offline assets and a write-only device
   enrollment automatically, unless you previously chose Forget device enrollment.
   No previous online report, separate vault or additional passphrase is needed.
   Check the device preparation message before disconnecting.
2. Prepare the report and optional evidence. Save as Draft keeps draft intent;
   Submit Report requires confirmation and queues the report for submission.
3. You may sign out, go offline and start a completely new report using the enrolled
   account email. The enrollment permits encryption only; it does not sign you in,
   reopen earlier reports or send anything. Save/queue the new report and evidence.
   An enrolled report can survive closing all browser windows and reopening the
   same profile. Keep that profile's storage and return to the same origin.
4. Reconnect and sign in with the original account. A currently verified matching
   citizen session can synchronize without another login. A guest/expired session
   receives the email/password form, and a different account must sign out first.
   Failed authentication preserves report input and attachments. Synchronization
   resumes automatically in an open application or from the online dashboard/My
   Reports recovery link. Never infer submission from local save: only the server
   acknowledgment gives a submitted reference.

The visible indicator distinguishes saved locally, awaiting authentication,
queued, synchronizing, failed/retry, synchronized draft and submitted with its
reference. Counts use verified account access or work already available in the
current page, and do not reveal another account's reports. Saved drafts stay
drafts after synchronization.

Forget device enrollment disables future automatic preparation on this browser
without deleting pending encrypted records. To enable it again, sign in normally
and choose Prepare this device for offline reports. Signing out revokes active
account access and decrypted keys; the explicitly retained write-only preparation
does not provide authenticated access.

If this browser has never been prepared during an authenticated online visit,
offline email entry proves no ownership and durable recovery is unavailable.
You can use the provisional same-page flow with its explicit warning: keep the
page open until its own normal online credential login binds the live key. A
matching session appearing in another tab cannot claim this unauthenticated work.
Closing or reloading first loses access to the key; the preserved ciphertext
cannot then be recovered through email or a later login. Beforeunload protection
warns about saved unbound reports as well as unsaved input. Historical unbound
records and ambiguous older email-only workspaces remain encrypted and unchanged.
Previously bound version 2 records remain recoverable by the original account. See
[RECOVERY_POLICY.md](RECOVERY_POLICY.md).

## Setup and established application commands

Use the existing Laravel/PHP, MySQL, Composer/npm and private-storage setup.
IndexedDB, Web Crypto and a secure browser context are required; use HTTPS outside
localhost. Keep the application's existing origin at `http://127.0.0.1:1366`.

The additive migration
`2026_12_13_000100_add_durable_offline_account_identity.php` is required before
serving the corrected client. Apply ordinary `php artisan migrate` through the
application's normal setup process. The correction task did not execute it
against the existing development database. Preserve the existing recovery key
and APP_KEY. Only a genuinely new installation may use the explicit provisioning
command described in [RECOVERY_POLICY.md](RECOVERY_POLICY.md).

From PowerShell in `C:\Users\mejba\Desktop\truth-uncovered`:

```powershell
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=1366
```

Run the existing queue worker in another window:

```powershell
php artisan queue:work --timeout=80
```

If the existing AI environment and model cache are already prepared, start the
unchanged optional duplicate detection service from `ai-service`:

```powershell
$env:HF_HUB_OFFLINE = '1'
$env:TRANSFORMERS_OFFLINE = '1'
.\.venv\Scripts\python.exe -m uvicorn app.main:app --host 127.0.0.1 --port 8001
```

Do not download the model again for offline-client testing. A completely uncached
first visit cannot work offline. Rebuild public modules after source changes.

## Limits and recovery

Evidence supports JPEG, PNG, WebP, PDF, MP4, WebM and MOV: at most 20 files and
32 MiB total. Individual limits are 10 MiB per image, 20 MiB per PDF and 32 MiB
per video. Listed institution lookup needs connectivity; free-text names and
division/district choices work offline. Server inspection still verifies bytes.

Metadata acknowledgement alone does not freeze attachments. Before any evidence
is accepted, a rejected first attachment can be replaced or removed after an
authoritative state check. Accepted evidence preserves the existing manifest
freeze rules. Corrections clear queued intent and require submission confirmation
again. Version conflicts preserve local changes for correction; unreadable
records remain stored while healthy records can continue.

Updates pause incompatible synchronization and offer simple save-and-reload
guidance. They do not clear IndexedDB or automatically discard an edited form.
Synchronization requires an open/reopened application; closed-browser delivery
is not promised. Legacy recovery stays separate at `/offline-legacy.html`, using
the original passphrase and the actual normally authenticated numeric account.

Back up the exact encrypted recovery private-key file, APP_KEY and required
previous keys, and database recovery registry/account identities together. Restore
those original materials together; missing material must never be replaced by
generating another identity. Read [RECOVERY_POLICY.md](RECOVERY_POLICY.md),
[ARCHITECTURE.md](ARCHITECTURE.md), [SECURITY_REVIEW.md](SECURITY_REVIEW.md),
[MANUAL_TESTING.md](MANUAL_TESTING.md) and [TEST_REPORT.md](TEST_REPORT.md).
Independent full regression testing is still required; this is not a production
readiness claim.
