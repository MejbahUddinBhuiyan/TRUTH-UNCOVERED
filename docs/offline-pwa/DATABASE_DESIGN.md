# Database and storage

The additive migration `2026_12_11_100000_add_offline_submission_tracking.php` adds these nullable columns to the existing `offline_drafts` table:

| Column | Purpose |
|---|---|
| report_id | Unique linked report ID; foreign key to reports.id, ON DELETE SET NULL |
| sync_manifest | Attachment synchronization tracking |
| submission_receipt | Final submission receipt |
| report_fingerprint | 64-character fingerprint for conflict checks |

The existing owner, client UUID, payload, version, status and timestamps remain. The migration ran successfully on the development MySQL database (20 migrations total; 14 offline_drafts columns). Server records use `synced` and `submitted` states; submission timestamps are null until explicit submission. Existing Report, Evidence and history tables are reused.

Browser database: `truth-uncovered-offline`, schema version 2 in the inspected source. Draft and vault records are owner-scoped; local guest owners use cryptographically random UUID identifiers. Existing account-bound records remain compatible. Local cryptographic context must not be changed merely to rename an owner. Association copies and verifies drafts with the destination vault rather than overwriting the guest original.

PHPUnit uses isolated in-memory SQLite; browser automation uses a separate temporary SQLite file and generated test credentials. Do not run destructive migrations against the development MySQL database.
