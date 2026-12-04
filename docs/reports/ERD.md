# Report Making — Database ERD

Module 1 · Member-4 (Irfath Ara Sarika, ID: 22201794) · Truth Uncovered (CSE471, Group 7, Section 03)

```mermaid
erDiagram
    users ||--o{ reports : "owns (user_id)"
    institutions ||--o{ reports : "tagged_in (nullable)"
    reports ||--o{ report_status_histories : "tracks"
    users ||--o{ report_status_histories : "changed_by (nullable)"

    users {
        bigint id PK
        string name
        string email UK
        string password
        boolean is_admin
        timestamps created_at_updated_at
    }

    institutions {
        bigint id PK
        uuid uuid UK
        string name
        string category
        string division
        string district
        boolean is_active
    }

    reports {
        bigint id PK
        uuid uuid UK "stable internal/integration identifier"
        string reference UK "nullable until submitted, e.g. TU-REP-2026-000001"
        bigint user_id FK
        bigint institution_id FK "nullable"
        string institution_name "nullable"
        string title "nullable in draft"
        string category "nullable in draft (ReportCategory enum)"
        text description "nullable in draft"
        date incident_date "nullable in draft"
        string incident_time "nullable"
        string division "nullable in draft (8 BD divisions)"
        string district "nullable in draft (64 BD districts)"
        string upazila_or_location "nullable"
        decimal latitude "nullable (10,7)"
        decimal longitude "nullable (10,7)"
        string identity_preference "anonymous / pseudonymous / verified_citizen"
        string status "draft / submitted / under_review / needs_info / verified / action_taken / closed / rejected"
        uuid client_draft_uuid UK "nullable, idempotency for drafts & offline sync"
        timestamp submitted_at "nullable"
        timestamps created_at_updated_at
        timestamp deleted_at "soft delete for unsubmitted drafts only"
    }

    report_status_histories {
        bigint id PK
        bigint report_id FK
        bigint changed_by FK "nullable"
        string from_status "nullable"
        string to_status
        string note "nullable"
        timestamp created_at
    }
```

## Keys and Indexes

| Table | Constraint / Index | Purpose |
|---|---|---|
| `reports` | `uuid` unique | Stable route key & cross-module identifier (`case_uuid`) |
| `reports` | `reference` unique (nullable) | Public-facing case reference (`TU-REP-YYYY-NNNNNN`) assigned at submission |
| `reports` | `client_draft_uuid` unique (nullable) | Prevents duplicate draft saves and supports Offline PWA draft promotion |
| `reports` | `rep_user_status_idx` (`user_id`, `status`) | Fast "My Reports" listing and draft/submitted counts |
| `reports` | `rep_cat_div_idx` (`category`, `division`) | Fast category & regional filtering |
| `reports` | `rep_status_submitted_idx` (`status`, `submitted_at`) | Reviewer queue sorting |
| `report_status_histories` | `rsh_report_created_idx` (`report_id`, `created_at`) | Ordered timeline per report |
