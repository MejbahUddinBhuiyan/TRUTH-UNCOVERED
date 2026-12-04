# Community Trust Score — Database ERD

Module 3 · Member-3 · Truth Uncovered (CSE471, Group 7)

```mermaid
erDiagram
    users ||--o{ verified_case_outcomes : "reviewed_by (nullable)"
    users ||--o{ trust_score_audit_logs : "triggered_by (nullable)"

    institutions ||--o{ verified_case_outcomes : "has"
    institutions ||--o| institution_trust_scores : "has one"
    institutions ||--o{ trust_score_contributions : "has"
    institutions ||--o{ trust_score_audit_logs : "has"

    institution_trust_scores ||--o{ trust_score_contributions : "is made of"
    verified_case_outcomes ||--o| trust_score_contributions : "contributes"

    users {
        bigint id PK
        string email UK
        boolean is_admin "added by this module, default false"
    }

    institutions {
        bigint id PK
        uuid uuid UK "public identifier"
        string name
        string category "InstitutionCategory enum"
        string division "8 divisions"
        string district "64 districts"
        text description "nullable"
        boolean is_active
        timestamps created_at_updated_at
    }

    verified_case_outcomes {
        bigint id PK
        uuid case_uuid "NOT unique: duplicates allowed, counted once"
        bigint institution_id FK
        string verification_state "unverified … verified … disputed"
        string outcome "pending / resolved / partially_resolved / unresolved"
        date effective_date "latest record of a case decides"
        smallint response_days "nullable"
        string review_note "nullable, admin only"
        bigint reviewed_by FK "nullable"
        boolean is_synthetic "always true in this module"
        timestamps created_at_updated_at
    }

    institution_trust_scores {
        bigint id PK
        bigint institution_id FK,UK
        decimal score "5,2 · NULL unless status = scored"
        decimal estimate "5,2 · admin only"
        decimal outcome_score "5,2"
        decimal responsiveness_score "5,2"
        string status "scored / insufficient_data / no_data"
        int eligible_case_count
        int resolved_count
        int partially_resolved_count
        int unresolved_count
        int response_sample_count
        decimal average_response_days "nullable"
        string calculation_version
        timestamp calculated_at
    }

    trust_score_contributions {
        bigint id PK
        bigint institution_trust_score_id FK
        bigint institution_id FK
        bigint verified_case_outcome_id FK
        uuid case_uuid "UNIQUE with institution_id"
        string outcome
        decimal outcome_points
        smallint response_days "nullable"
        decimal response_points "nullable"
        string calculation_version
    }

    trust_score_audit_logs {
        bigint id PK
        bigint institution_id FK
        bigint triggered_by FK "nullable = system"
        string reason "outcome_created, manual_api, seeder …"
        json previous_result "nullable"
        json new_result
        boolean changed
        string calculation_version
        timestamp created_at
    }
```

## Keys and indexes

| Table | Constraint / index | Purpose |
|---|---|---|
| institutions | `uuid` unique | Stable public ID used in every URL and API |
| institutions | `inst_cat_div_dist_idx` (category, division, district) | Fast filtering |
| verified_case_outcomes | `vco_case_uuid_idx` | Finding all records of one case |
| verified_case_outcomes | `vco_inst_state_outcome_idx` | Loading an institution's outcomes |
| institution_trust_scores | `its_institution_unique` | One score row per institution |
| trust_score_contributions | `tsc_inst_case_unique` (institution_id, case_uuid) | **A case can never contribute twice** |
| trust_score_audit_logs | `tsal_inst_created_idx` | Reading an institution's history |

Short explicit names keep every index under MySQL's 64-character limit.

All foreign keys to `institutions` cascade on delete. Foreign keys to `users` set NULL on delete, so audit logs survive if a user account is removed.

## How data flows

```
verified_case_outcomes (save/delete)
        │  VerifiedCaseOutcomeObserver
        ▼
VerifiedOutcomeChanged event ──► RecalculateInstitutionTrust listener
        │
        ▼
TrustScoreRecalculator  (one DB transaction, row lock)
   1. load all rows of the institution
   2. keep only the latest row of each case_uuid
   3. keep only verified + final outcome
   4. TrustScoreCalculator (pure maths, config/trust.php)
   5. upsert institution_trust_scores
   6. replace trust_score_contributions
   7. insert trust_score_audit_logs (previous → new)
        │
        ▼
PublicTrustView  ──►  /api/v1/...  and  /trust/... pages
(decides which fields the public may see)
```
