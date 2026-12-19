# Architecture

## Entry and online integration

`offline-report.html` loads public modules copied by Vite. The bilingual interface
uses existing report fields and styles. A submission guard is installed before
credential controls exist; controls stay disabled until essential handlers are
ready. Optional legacy discovery has a bounded independent failure path.
IndexedDB open/transaction operations have bounded failure handling. Passwords
are requested only when genuine online authentication is available and remain
temporary page memory.

The ordinary Blade form still posts to the existing report endpoint through its
existing validation and services. The bridge retains its input while awaiting
the POST acknowledgement. A network failure during that POST can save encrypted
local fallback with the same client UUID. If the server already submitted the
exact owned payload, synchronization adopts that report's existing receipt;
divergent payloads or uncertain evidence stay preserved as conflicts.

## Additive encrypted storage and ownership

The separate IndexedDB database `truth-uncovered-simple-offline` retains database
version 1 and its `config`, `workspaces`, `reports` and `leases` stores. Workspace
metadata remains schema version 2; its enrollment-proof field is additive. Legacy
databases and ciphertext are not cleared.
Random AES-256-GCM keys encrypt fields, evidence bytes/metadata, queue intent and
receipts with fresh IVs and authenticated workspace/report/attachment context.
UUIDs identify reports and evidence. Revision compare-and-replace protects local
mutations.

A version 2 recovery envelope seals the content key, workspace UUID and durable
server account UUID. Numeric IDs support existing authorization; email and its
hash are discovery hints. Email equality never establishes historical ownership.
The existing additive account-identity/recovery-registry migration is a prerequisite
if not already installed; the final enrollment correction requires no new
migration and did not apply one to development. Email changes retain identity;
deletion and same-email registration cannot inherit it. Revocation rejects
enrollment, recovery and simplified sync.

Normal online citizen visits automatically prepare write-only device enrollment;
no previous report, separate vault or passphrase is required. The authenticated,
CSRF-protected `POST /reports/offline-api/enrollment` returns public RSA material,
the durable account UUID, issuance/expiration and an integrity-protected proof.
The proof uses the existing Laravel authenticated encryption and binds version,
write-only purpose, account/key identities and timestamps. The `config` store
keeps this minimum public/write-only material plus an email hash. Neither the
proof nor local metadata creates an authenticated session or permits recovery,
reading or uploading.

An enrolled browser can create a new offline workspace after logout. Its version
3 RSA envelope seals the existing content key/workspace/account fields plus the
SHA256 of the proof. Its schema version 2 workspace metadata retains the proof
for server validation. Preparation expires after 90 days and renews through an
authenticated online visit; already sealed pending work remains recoverable by
its legitimate authenticated owner after expiry. **Forget device enrollment**
removes future preparation permission and records an opt-out from automatic
enrollment until explicitly enabled. It preserves all encrypted pending records
and their workspace recovery proofs.

A never-enrolled or expired-enrollment provisional workspace initially has only a live
in-memory key. A successful credential POST initiated in that same page can bind
its live workspace; merely observing a matching session from another tab cannot
claim it. Valid enrolled preparation creates account-bound workspaces without
fabricating reachable/authenticated session context. Never-enrolled users see
explicit page-loss warnings and saved unbound reports trigger before-unload
protection. Historical provisional ciphertext cannot be claimed by email after
key loss; it remains untouched.
Email-only version 1 envelopes remain encrypted and are not silently migrated or
reassigned. See [RECOVERY_POLICY.md](RECOVERY_POLICY.md) for compatibility limits.

## Authentication and key lifecycle

No-store session context supplies genuine citizen identity and CSRF protection.
Normal Laravel login establishes authentication. The same verified account can
synchronize without a redundant credential prompt. Guest, expired-session,
wrong-account and failed-password states preserve input/evidence and offer an
accessible credential form when required. Revoked offline access remains a
reachable citizen context with `offline_status: revoked` and no usable account
UUID; protected operations reject it. Async login responses recheck
editing/generation state; failures preserve report input/evidence. An observed
account switch clears credentials and active UI access, aborts old sync work and
suspends input for its intended owner before ordinary dirty-form deferral.

Authenticated recovery checks version 2/3 envelope identity, workspace UUID and
pinned recovery-key ID. Version 3 additionally validates proof integrity,
purpose/account/key/timestamps and its sealed SHA256 hash. Enrollment expiry
restricts new preparation, never historical owner recovery. Logout broadcasts
clear active decryption keys and authenticated UI access across open tabs while
retaining only authorized write-only preparation and encrypted work. Missing,
empty, corrupt or mismatched established key
material fails closed. Requests never generate a replacement key. Valid existing
encrypted RSA-4096 material is adopted into the key registry without rewriting
it. Explicit clean-install provisioning uses an exclusive lock and atomic rename;
it is not a lost-key restore procedure. The standalone public-key response
expires after 24 hours; authenticated enrollment authorizes that same key for a
separate 90-day preparation period. Recovery uses the original key regardless of
public-cache freshness.

Backups must preserve the exact encrypted private key, APP_KEY/needed previous
keys and the database registry/account identities together. No automatic rotation
is implemented. The encryption is server-assisted: the server can recover sealed
content keys after authentication.

## Synchronization and correction

The foreground coordinator uses existing offline report services: sync a private
draft, upload missing evidence, and submit only explicitly queued/confirmed
reports. Existing report validation, lifecycle, Evidence Vault services and
duplicate-detection observers remain involved. Submission never publishes or
approves a report automatically.

Visible status distinguishes local saving, authentication required, queued,
synchronizing, failed/retry, synchronized draft and acknowledged submission with
reference. Dashboard/My Reports links return to the recovery workspace. Locked
counts use only ciphertext belonging to a verified account; unlocked status can
exclude acknowledged submissions without exposing other accounts' content.
Scoped authentication/synchronization notices clear when their corresponding
condition succeeds, preserve unrelated messages and avoid repetitive polling
toasts. Only an authoritative server receipt permits a submitted state; saved
draft intent never automatically becomes final submission.

Per-report locks/IndexedDB leases coordinate saves, editing transitions and sync
metadata; short local mutations do not hold a lock across network waits. Editing
leases defer uploads while a report is actively edited. Acknowledgements reconcile
server versions without replacing newer local content. Version conflicts obtain
owned authoritative state and preserve local changes for correction with fresh
submission confirmation. UUID idempotency prevents duplicate server reports.

Metadata acknowledgement and accepted evidence are distinct. Authoritative state
reports `evidence_accepted` and `attachments_mutable`; uncertain upload results are
checked before manifest correction. Before evidence acceptance a rejected file
can be replaced/removed; afterward the existing manifest integrity rules apply.
Receipts and final account checks precede exact-revision local cleanup. Individual
unreadable records stay encrypted and do not prevent healthy work from syncing.

Deletion reloads and locks report then evidence and repeats authorization inside
the transaction. Offline submission locks draft, report and required evidence.
Sensitive failures log safe class/code/correlation diagnostics without exception
messages, SQL bindings, bodies or credentials; sensitive server errors stay generic.
See [BACKEND_CORRECTIONS.md](BACKEND_CORRECTIONS.md).

## Service worker and legacy boundary

Only explicit public assets/shells are cached. Authenticated responses, CSRF,
private APIs, evidence and identity documents are never cached. Waiting updates
remain pending during editing; update coordination checks other browser tabs.
Controller changes pause incompatible sync and offer save-and-reload guidance
without clearing IndexedDB or automatically losing unsaved input.

Legacy recovery remains at `/offline-legacy.html`, preserving passphrases and
encrypted formats. Normal server authentication supplies its numeric account;
remembered localStorage hints do not authorize an account vault. Optional database
enumeration failure cannot permanently block the direct recovery route. There is
no implicit migration or guest reassignment into the simplified workflow.
