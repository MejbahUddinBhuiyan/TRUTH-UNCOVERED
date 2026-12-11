# Data retention policy

**Status: implemented with PROPOSED periods. The periods must be approved by the group leader before any real use.** No claim of compliance with national law is made.

| Request state | NID image | Metadata and decision |
|---|---|---|
| Pending / under review | Kept until a decision (no automatic expiry) | Kept |
| Approved | Erased 30 days after approval (`IDENTITY_RETENTION_APPROVED_DAYS`) | Kept; badge stays valid |
| Rejected | Erased 30 days after rejection (allows a question or appeal) | Kept |
| Revoked | Erased 30 days after revocation | Kept |
| Cancelled | Erased immediately; retried by the cleanup command if it fails | Kept |

**Abandoned pending requests (proposed, not automated):** an administrator should reject requests older than 90 days with reason "other"; the 30-day rule then applies.

## Cleanup

```powershell
php artisan verification:purge-documents --dry-run
php artisan verification:purge-documents
```

Scheduled daily at 03:15 in `routes/console.php`. Locally run `php artisan schedule:work` to test it.

- Selects only documents with `retention_until` in the past and `retention_hold = false`.
- Deletes the ciphertext, soft-deletes the document row, writes `document_purged` to both histories.
- Idempotent; a missing file counts as erased; a failed deletion is reported (exit code 1) and retried.
- Touches only `storage/app/private/identity-verification`; never incident evidence.

## Backups

Backups taken before erasure may still contain the encrypted file and its wrapped key. Keep backups short-lived and protected, and keep the master key out of database backups.
