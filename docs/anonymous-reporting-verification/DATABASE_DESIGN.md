# Database design

Existing tables reused: `users`, `reports` (`identity_preference`, `user_id`), `admin_audit_events`. No duplicate users/reports tables. Nothing is dropped or renamed.

## Changes to `users`

| Column | Type | Notes |
|---|---|---|
| `citizen_verified_at` | timestamp, nullable, indexed | Cache of the approved request. Written only inside approval/revocation transactions. Not fillable. Unrelated to `email_verified_at`. |

## `citizen_verification_requests` (authoritative state)

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| uuid | uuid, unique | used in URLs |
| public_reference | varchar(20), unique | `TU-VER-000001` |
| user_id | FK users, cascade | owner |
| status | varchar(20) | pending, under_review, approved, rejected, cancelled, revoked |
| active_lock | bigint, **unique**, nullable | = user_id while pending/under_review → database blocks a second active request |
| consent_version, consented_at, submitted_at | | consent record |
| review_started_by / _at | FK users nullOnDelete | |
| reviewed_by / reviewed_at | FK users nullOnDelete | approval/rejection |
| rejection_reason | varchar(40) | code |
| citizen_feedback | varchar(500) | shown to citizen |
| internal_note | text | never shown to citizen |
| cancelled_at, revoked_by, revoked_at, revocation_reason | | |
| version | int | optimistic concurrency |
| timestamps | | |

Indexes: `(status, submitted_at)`, `(user_id, created_at)`.

## `citizen_verification_documents`

| Column | Type | Notes |
|---|---|---|
| id, uuid | | |
| verification_request_id | FK, cascade | |
| storage_key | char(64) hex, unique | random file name |
| wrapped_key, key_id, encryption_version | | data key wrapped by master key |
| mime_type, file_size, width, height, sha256 | | of the sanitized image |
| uploaded_at, retention_until, retention_hold | | retention |
| deleted_at | soft delete | = ciphertext erased |

No NID number column exists.

## `citizen_verification_events` (append-only)

`id, verification_request_id, actor_user_id, event_type, previous_status, new_status, reason, created_at`.

Admin events are also written to `admin_audit_events` (`subject_type = citizen_verification`).

## ER diagram

```mermaid
erDiagram
    users ||--o{ reports : "owns (private)"
    users ||--o{ citizen_verification_requests : requests
    citizen_verification_requests ||--o{ citizen_verification_documents : "has (1 current)"
    citizen_verification_requests ||--o{ citizen_verification_events : history
    users |o--o{ citizen_verification_events : actor
    users |o--o{ admin_audit_events : actor
```

## Inspect in phpMyAdmin

http://localhost/phpmyadmin → your database → `citizen_verification_requests`, `citizen_verification_documents`, `citizen_verification_events`, `users.citizen_verified_at`. You will see metadata and a base64 `wrapped_key`, never an image.
