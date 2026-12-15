# Security notes after corrections

This documents implemented boundaries and remaining limits. Executed evidence and
finding statuses are in the correction reports listed in [TEST_REPORT.md](TEST_REPORT.md).
It is not a production readiness certification.

## Credentials and authentication

A fail-closed submit guard precedes rendered credentials; essential handlers must
be ready before controls are enabled. The password has no form-field name for a
native GET fallback. Offline provisional entry collects an intended email only.
Passwords are requested when online authentication can occur, used through normal
Laravel login/CSRF/throttling, and never stored, broadcast, logged, placed in URLs
or included in sync payloads. IndexedDB failure and delayed legacy discovery do
not expose an unguarded credential form.

Delayed failed login responses preserve text and selected evidence. Account
switches clear temporary credentials and visible/key access before deferring for
unsaved edits, abort old requests and retain input for its original owner.
JavaScript cannot guarantee physical erasure of garbage-collected strings;
browser password managers, developer tools and compromised devices remain outside
these storage controls.

## Durable ownership and compatibility

Version 2 workspaces use non-reusable durable server account UUIDs. Recovery and
simplified sync validate that identity, rather than accepting email equality.
Email changes preserve ownership. Deleting an account ends its recovery rights;
a same-email registration gets a different UUID. Offline revocation rejects
recovery/sync but cannot erase plaintext or keys already held by a running client.

An authenticated, CSRF-protected online visit prepares 90-day write-only device
enrollment without a previous online report, vault or passphrase. The persisted
proof is integrity-protected and bound to purpose, durable account/key identities
and timestamps. It authorizes only encryption of new local work, including after
logout. It supplies no authenticated session, reading, recovery or upload access.
Version 3 envelopes seal the proof's SHA256 alongside the workspace/account UUIDs
and content key; recovery validates the proof and its hash under the current
legitimate owner's session. Preparation expiry does not destroy pending recovery.
Forgetting enrollment disables future automatic preparation while preserving
encrypted records and their own proofs. Existing version 2 envelopes remain
supported. Revoked offline access remains a reachable server context with no
usable account UUID, and protected operations fail closed.

Completely unauthenticated entry proves no ownership. A live provisional key can
be bound only after a successful credential POST initiated by that page while
the author still holds it. An ambient matching session from another tab cannot
claim that key. Previously authenticated pages retain automatic synchronization.
Historical provisional ciphertext cannot be assigned by first-claim email recovery after key
loss. Ambiguous version 1 email-only workspaces remain preserved and locked for a
separately verified future recovery process. Legacy passphrase recovery remains
separate and selects the actual authenticated numeric account. Full policy and
migration requirements appear in [RECOVERY_POLICY.md](RECOVERY_POLICY.md).

## Encryption and recovery operations

AES-256-GCM encrypts report/evidence content with fresh IVs and authenticated
context. Usable content keys remain in page memory. Version 2/3 RSA-4096 OAEP/SHA-1
envelopes contain the random content key, workspace UUID and durable account UUID;
SHA-1 here matches PHP 8.2 OpenSSL OAEP, not a password verifier. This is
server-assisted encryption, not end-to-end encryption.

The exact private recovery file is encrypted under APP_KEY outside the public
tree. Its public fingerprint is pinned in the database registry. Requests never
provision replacement material; missing, empty, corrupt and mismatched keys fail
closed while preserving reports. Explicit provisioning is limited to clean new
installations. Back up/restore the encrypted private file, APP_KEY/required
previous keys and database registry/account identities together. The standalone
public-key response has a 24-hour freshness limit; authenticated enrollment uses
the same pinned key for its separate 90-day preparation period. Neither expiry
rotates or replaces the private key. The final enrollment correction requires no
new migration; the existing durable-identity/registry migration is a prerequisite.

## Integrity, concurrency and diagnostics

Existing citizen authorization, report validation/lifecycle and evidence services
remain in use. Per-report locks/revisions and editing leases protect concurrent
local work. Server acknowledgements cannot acknowledge a newer local revision.
Version conflicts retain changes for correction. Stable UUIDs and server receipts
make retries idempotent, including an exact owned online POST whose response was
lost. Local deletion follows a validated receipt and account recheck.

Metadata acknowledgement does not prove evidence acceptance. Authoritative state
permits rejected-file repair only while the backend allows manifest changes;
accepted evidence keeps the original freeze/integrity rules. Corrections require
submission confirmation again. Deletion reauthorizes inside report/evidence locks;
submission checks required evidence under those locks. User-supplied baseline:
the real MariaDB two-connection concurrency test passed with 12 assertions before
this final correction. This final enrollment session did not rerun that opt-in
disposable-schema test; retained SQLite/browser reruns do not independently
establish database lock scheduling.

Sensitive exceptions record fixed safe codes, exception classes and correlation
IDs without messages, SQL bindings, request bodies or credentials. Error responses
are generic. Other application logging and custody/audit behavior remain enabled.
See [BACKEND_CORRECTIONS.md](BACKEND_CORRECTIONS.md).

## Remaining client and operational limits

- XSS, malicious extensions, an unlocked page or device malware can access displayed
  content and memory keys. Shared devices require caution.
- Visible routing metadata includes UUIDs, durable workspace account identity,
  revisions, ciphertext sizes and an unkeyed email hash; known emails can be guessed
  against that hash.
- Browser eviction, clearing site data, private browsing, quota failure and device
  loss can destroy unsent data. Failed saves do not count as successful storage.
  Unreadable records are isolated and preserved rather than automatically deleted.
- Offline reopening after loss of a page key requires normal online authentication
  for an already bound version 2/3 workspace. Unbound provisional work may be
  unrecoverable after closing/reloading.
- Synchronization needs an open/reopened client and a working server. Waiting
  updates/controller changes pause incompatible work and preserve input/IndexedDB;
  no closed-browser delivery is promised.
- Service worker caches contain public allowlisted assets only. Private responses,
  evidence, authentication, CSRF and identity documents remain uncached. HTTPS,
  protected private backups and the application's broader session/XSS controls are
  still necessary. Independent full regression and operational review remain due.
