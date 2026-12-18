# Database Design — Fraud & Spam Moderation

## Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o{ reports : "authors"
    users ||--o{ report_flags : "submits flag"
    users ||--o{ moderation_cases : "assigned admin"
    users ||--o{ moderation_decisions : "records decision"
    users ||--o{ moderation_decisions : "target offender"
    users ||--o{ user_moderation_actions : "subject user"
    users ||--o{ user_moderation_actions : "issuing / revoking admin"

    reports ||--o{ report_flags : "receives"
    reports ||--o{ moderation_cases : "reviewed via"
    reports ||--o{ moderation_decisions : "receives"
    reports ||--o| public_case_summaries : "synchronized reference"

    moderation_cases ||--o{ report_flags : "groups"
    moderation_cases ||--o{ moderation_decisions : "resolved by"
    moderation_cases ||--o{ user_moderation_actions : "optionally triggers"

    reports {
        bigint id PK
        uuid uuid UK
        string reference UK
        bigint user_id FK
        string status
        string moderation_visibility
        timestamp moderation_hidden_at
        bigint moderation_hidden_by FK
    }

    report_flags {
        bigint id PK
        bigint report_id FK
        bigint flagged_by_user_id FK
        bigint moderation_case_id FK
        string reason
        text additional_details
        string review_status
        string active_lock_token UK
        bigint reviewed_by FK
        timestamp reviewed_at
    }

    moderation_cases {
        bigint id PK
        uuid uuid UK
        bigint report_id FK
        bigint active_lock_report_id UK
        string status
        string priority
        int eligible_flag_count
        int threshold_at_creation
        bigint assigned_admin_id FK
        int version
        timestamp queued_at
        timestamp reviewed_at
        timestamp resolved_at
    }

    moderation_decisions {
        bigint id PK
        bigint moderation_case_id FK
        bigint report_id FK
        bigint administrator_id FK
        string action
        string previous_visibility
        string new_visibility
        text decision_reason
        boolean confirms_violation
        bigint target_user_id FK
        string violation_scope
        timestamp overturned_at
        timestamp created_at
    }

    user_moderation_actions {
        bigint id PK
        bigint user_id FK
        bigint administrator_id FK
        bigint related_moderation_case_id FK
        string action_type
        text reason
        timestamp starts_at
        timestamp expires_at
        timestamp revoked_at
        bigint revoked_by FK
        text revocation_reason
    }
```

## Concurrency & Cross-Database Uniqueness Guarantees

- **MySQL 8 / MariaDB / SQLite Compatibility:** Neither MySQL nor SQLite supports identical partial index syntax on `WHERE ...`. Instead:
  - `report_flags.active_lock_token` stores `"{report_id}:{flagged_by_user_id}"` while `review_status = 'pending'`, and `NULL` once upheld/dismissed/withdrawn. A `UNIQUE` constraint on `active_lock_token` guarantees one active flag per citizen per report while preserving full historical rows.
  - `moderation_cases.active_lock_report_id` stores `report_id` while `status` is unresolved (`pending_review` or `under_review`), and `NULL` when resolved/dismissed. A `UNIQUE` constraint on `active_lock_report_id` prevents concurrent duplicate active moderation cases while allowing future legitimate re-review cases.
  - `moderation_cases.version` provides optimistic concurrency protection so two administrators cannot silently overwrite each other's decisions (`409 STALE_MODERATION_CASE`).

## Integration Contracts With Other Group Features

- **Public Report Directory & Public API:** `PublicCaseSummary::scopePubliclyVisible()` checks `whereDoesntHave('report', fn ($q) => $q->withTrashed()->where('moderation_visibility', 'hidden'))`, ensuring hidden reports disappear across directory listing, filters, direct summary lookup, and public API routes while leaving `public_case_summaries.approval_status` and `visibility` intact for clean restoration.
- **Evidence Vault & Report Lifecycle:** Hiding a report never deletes rows from `reports`, `evidence_items`, or `report_status_histories`.
- **Admin Audit Log (`admin_audit_events`):** `AdminAuditLogQuery` reads `moderation.*` events directly via its existing `admin_audit_events` UNION query.
- **Offline PWA & Report Making:** `ReportService::submitReport()` checks `RepeatOffenderService::activeReportingRestriction()` before transitioning drafts or creating submitted reports.
