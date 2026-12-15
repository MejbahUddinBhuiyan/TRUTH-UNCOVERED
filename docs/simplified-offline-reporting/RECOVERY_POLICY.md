# Offline ownership and recovery policy

The additive migration `2026_12_13_000100_add_durable_offline_account_identity.php`
assigns each existing account a random, unique `offline_account_id`, assigns new
accounts a fresh identity, and creates the recovery-key identity registry. Run
ordinary `php artisan migrate` through the application's approved deployment
process before serving the client if this prerequisite is not already installed.
The final enrollment correction adds no new migration and did not apply a
migration to the development database. The prerequisite migration has no
destructive rollback: use a forward migration to preserve identities and the
registry.

Version 2 workspaces seal the workspace UUID, durable account identity and random
content key. Recovery and every simplified synchronization request verify that
identity against the authenticated account. Numeric account IDs remain necessary
for the existing authorization contract; email is a routing/display hint only.
An email change keeps the same identity. Deleting an account ends its recovery
rights; registering the same email creates a different identity and cannot open
the old workspace. Never manually copy an old identity to a replacement account.

A normal authenticated citizen visit prepares this browser profile for future
offline reporting, even if the citizen has never created an online report. The
CSRF-protected enrollment endpoint returns public RSA encryption material and an
integrity-protected, write-only enrollment proof. The proof binds its purpose,
durable account UUID, pinned recovery-key ID and issuance/expiration times using
the application's existing authenticated encryption. The browser persists only
that preparation material and an email hash for discovery; it never persists a
password, plaintext report, raw content key or private recovery key.

Enrollment is not authentication. It permits this device to encrypt a completely
new offline workspace for the enrolled account, including after logout, without
a separate vault or passphrase. A version 3 recovery envelope seals the content
key, workspace/account UUIDs and SHA256 of the enrollment proof. Workspace
metadata remains schema version 2 and retains that proof beside the encrypted
envelope. Recovery requires a genuine, current citizen session; the server checks
the authenticated account, envelope identity, pinned key, proof integrity,
purpose/timestamps and sealed proof hash. The proof alone cannot read a report,
recover a key, upload evidence or submit anything. Existing version 2 envelopes
retain their original authenticated recovery behavior.

Write-only enrollment lasts 90 days. The normal client stops using expired
enrollment for new durably recoverable offline work until an authenticated online
visit renews it. A client clock/public key cannot enforce a cryptographic offline
creation deadline; server-side recovery and upload always require current account
authorization. Expiration does not invalidate already sealed pending work: its legitimate
authenticated owner can still recover it after the preparation period ends.
Logout ends authenticated access and clears active decrypted keys; only this
explicitly permitted write-only preparation remains. The device-enrollment status
and **Forget device enrollment** control explain this behavior. Forgetting removes
future preparation permission and disables automatic re-enrollment on that device
until the citizen explicitly enables it again. It preserves pending encrypted
records and their own recovery proofs, so forgetting does not destroy recovery.

Set `offline_access_revoked_at` on the account to revoke offline recovery and
synchronization. Revocation preserves ciphertext and the account identity. It
cannot erase keys or plaintext already held by a running browser or restore data
that a browser evicted. Ordinary account authentication and existing online
features retain their existing policies. Any administrative restoration of
revocation must establish the original account holder through the application's
normal account-recovery process; email equality alone is insufficient.
Session context and successful JSON login identify revoked offline access as
`offline_status: revoked` with no usable account UUID. This remains a reachable,
authenticated server response; enrollment, recovery and simplified synchronization
still fail closed. Previously issued enrollment cannot bypass revocation.

Version 1 email-only simplified workspaces are ambiguous: email history cannot
be reconstructed from those envelopes. They remain encrypted in IndexedDB and
are never silently assigned, decrypted, overwritten or deleted by the new client.
An independent, authenticated ownership-recovery procedure is needed before any
future version can migrate them. The separate legacy passphrase vault retains its
original format, numeric-account selection and passphrase verification.

Offline account entry without prior valid enrollment proves no account ownership.
A newly authored provisional workspace has no recoverable account envelope. Its
live in-memory key may be bound after an ordinary credential login initiated
explicitly by that same page while the intended author still holds the active
editor/key. A matching account session observed in another tab does not claim
provisional work. This proves current authentication and live key possession;
it cannot establish who historically typed a wholly unauthenticated report or
protect an unattended, already-open editor from someone controlling that same
browser. There is no email-only
server recovery or first-claim recovery of historical provisional workspaces.
Closing/reloading that provisional session before binding loses its in-memory
key; preserve its ciphertext, but do not promise that it can be recovered. Sign
in successfully during an online visit before relying on durable offline
recovery. The provisional interface warns that closing the page can lose access,
including before-unload protection when saved unbound reports are present. These
warnings do not turn preserved historical unbound ciphertext into recoverable
data. An old email hint is never sufficient to reveal a previously saved report
to a new account.

The public-key endpoint reads an existing private identity; it never creates or
replaces one. Existing valid encrypted RSA4096 material is adopted into the
database registry without rewriting its bytes. The registry pins the SHA256 ID
of the public PEM. Missing, empty, corrupt, incorrectly protected or differently
identified material makes recovery unavailable and preserves local reports.

For a genuinely new installation that has never held encrypted offline reports,
run `php artisan offline:provision-recovery-key --new-install` once, after the
additive migration. It uses an exclusive lock and an encrypted temporary file
followed by an atomic rename. It refuses any existing key path or registry entry.
The flag is an operator assertion of a clean installation, not a restore command.
Never run it to repair lost established material. A failed setup may require
operator review of its encrypted temporary file; never infer a new identity from
an empty file.

Back up the **exact encrypted recovery private-key file**, the protecting
**APP_KEY** (and any required previous keys), and the **database including the
recovery registry and durable account identities** together. Keep backups private
and use one consistent recovery identity on all application instances. Restore
those original materials together; restore is the supported recovery procedure.
No automatic rotation or replacement is supported. The previous private key and
APP_KEY were not changed by this correction.

The unauthenticated public-key endpoint has a 24-hour `expires_at` freshness
limit; directly authenticated version 2 sealing requires an unexpired response.
Authenticated enrollment supplies the same pinned public key for its separate
90-day preparation period. Enrollment renewal requires genuine authentication.
Neither freshness expiration rotates the RSA identity or makes a lost private
key replaceable. A stale/mismatched key ID fails closed; existing ciphertext stays
in IndexedDB until the original identity is restored or a separately verified
recovery procedure becomes available. Browser eviction or deletion of the
profile can still lose pending records, and synchronization requires an open or
reopened app. These policy guarantees do not constitute a full-suite or
production-readiness certification.
