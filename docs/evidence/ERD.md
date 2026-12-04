# ERD – Encrypted Evidence Vault

```mermaid
erDiagram
    users ||--o{ reports : "owns (user_id)"
    reports ||--o{ evidence_items : "has (report_id)"
    users ||--o{ evidence_items : "uploaded (uploaded_by)"
    users |o--o{ evidence_items : "deleted (deleted_by)"
    evidence_items ||--o{ evidence_access_logs : "custody log"
    users |o--o{ evidence_access_logs : "actor (user_id)"

    evidence_items {
        bigint id PK
        uuid uuid UK "used in URLs"
        bigint report_id FK
        bigint uploaded_by FK
        bigint deleted_by FK "nullable"
        string original_name "display only"
        string description "nullable"
        string kind "image|document|video"
        string mime_type "detected from bytes"
        string extension
        bigint size_bytes
        char sha256 "plaintext hash, integrity"
        string storage_key UK "random, file name"
        text wrapped_key "data key wrapped by master key"
        string key_id
        tinyint encryption_version
        string watermark_storage_key UK "nullable"
        text watermark_wrapped_key "nullable"
        bigint watermark_size_bytes "nullable"
        uuid idempotency_key "unique with uploaded_by"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "soft delete"
    }

    evidence_access_logs {
        bigint id PK
        bigint evidence_item_id FK
        bigint user_id FK "nullable"
        string action "uploaded|previewed|downloaded|deleted|integrity_checked"
        string channel "web|api|cli|seed"
        timestamp created_at
    }
```

`reports` and `users` belong to other modules and are not changed. File bytes are never stored in MySQL; ciphertext lives in `storage/app/private/vault/<2 chars>/<storage_key>.tuev`.
