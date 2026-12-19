# Architecture

## 1. Privacy boundary (stated honestly)

- **Public anonymity:** public pages and public APIs never contain the reporter's name, email, user id, profile link, verification reference or NID data. The server decides the only reporter text (`PublicReporterLabel`); nothing is hidden with CSS or JavaScript.
- **Internal ownership:** `reports.user_id` is kept so the citizen can track their report. Anonymous reports are therefore **not untraceable**: authorized administrators and the server operator can associate a report with its account.
- **No stable pseudonym** is shown publicly, so separate anonymous reports cannot be linked to each other.
- Citizen verification and anonymity are independent: a verified citizen can still report anonymously, and verification is never needed to report.

## 2. System architecture

```mermaid
flowchart LR
    C[Citizen browser] -->|HTTPS, CSRF| W[Laravel web routes]
    A[Admin browser] -->|auth + admin middleware| W
    W --> RF[Report form + ReportService]
    W --> CV[CitizenVerificationController]
    W --> AR[CitizenVerificationReviewController]
    CV --> RS[VerificationRequestService]
    AR --> VS[VerificationReviewService]
    RS --> IN[NidImageInspector<br/>finfo + GD re-encode]
    RS --> ST[NidDocumentStorageService]
    VS --> ST
    ST -->|XChaCha20-Poly1305<br/>secretstream| FS[(storage/app/private/<br/>identity-verification)]
    RS --> DB[(MySQL)]
    VS --> DB
    VS --> AU[admin_audit_events]
    VS --> N[Mail notification]
    PUB[Public pages / API] --> PL[PublicReporterLabel] --> DB
```

## 3. Use cases

```mermaid
flowchart LR
    citizen((Citizen)) --- U1[Submit report anonymously]
    citizen --- U2[Request Verified Citizen badge]
    citizen --- U3[Track / cancel request]
    admin((Administrator)) --- U4[Review queue]
    admin --- U5[View protected NID image]
    admin --- U6[Approve / reject]
    admin --- U7[Revoke badge]
    public((Public visitor)) --- U8[Read public report as Anonymous Citizen]
    scheduler((Scheduler)) --- U9[Erase expired NID images]
```

## 4. Anonymous reporting activity

```mermaid
flowchart TD
    S([Signed-in citizen]) --> F[Open existing report form]
    F --> D[Enter incident details]
    D --> P{Identity preference}
    P -->|default| AN[Anonymous]
    P --> PS[Protected alias]
    P -->|only with current badge| VC[Verified Citizen attribution]
    AN & PS & VC --> SUB[Submit]
    SUB --> V{Server validation}
    V -->|verified_citizen without badge| ERR[Error, nothing submitted]
    V -->|ok| SAVE[Report saved with private user_id]
    SAVE --> REV[Normal admin review / publication]
    REV --> PUBL[Public summary: Anonymous Citizen<br/>or Verified Citizen badge, never a name]
```

## 5. Citizen verification activity

```mermaid
flowchart TD
    A([Citizen]) --> B[Open verification page]
    B --> C{Admin, verified or active request?}
    C -->|yes| X[No new request]
    C -->|no| D[Upload JPEG/PNG + consent]
    D --> E[Validate type, size, dimensions, decode]
    E -->|invalid| ER[Error, nothing stored]
    E --> F[Re-encode, encrypt, write file]
    F --> G[Transaction: lock user, insert request + document + event]
    G -->|fails| H[Delete file, show error]
    G -->|ok| I[Pending]
```

## 6. Verification sequence

```mermaid
sequenceDiagram
    actor Citizen
    actor Admin
    participant App as Laravel
    participant Vault as Private storage
    participant DB as MySQL
    Citizen->>App: POST /citizen/verification (multipart)
    App->>App: inspect + re-encode image
    App->>Vault: write ciphertext (random name)
    App->>DB: request(pending) + document + event
    Admin->>App: POST start-review (version)
    App->>DB: lock row, pending→under_review
    Admin->>App: GET document
    App->>App: authorize + audit
    App->>Vault: read + authenticate whole file
    App-->>Admin: image (no-store)
    Admin->>App: POST approve (version, checklist)
    App->>DB: lock, under_review→approved, users.citizen_verified_at
    App->>DB: event + admin_audit_event
    App-->>Citizen: email: status changed (no document data)
```

## 7. State transitions

```mermaid
stateDiagram-v2
    [*] --> pending: citizen submits
    pending --> under_review: admin starts review
    pending --> cancelled: citizen cancels
    under_review --> approved: admin approves
    under_review --> rejected: admin rejects
    approved --> revoked: admin revokes
    cancelled --> [*]
    rejected --> [*]
    revoked --> [*]
```

A citizen with a rejected, cancelled or revoked request may open a **new** request. Old requests are never restored.

## 8. Secure NID upload and retrieval

```mermaid
flowchart LR
    U[Upload] --> M[finfo MIME + extension]
    M --> H[getimagesize: dimensions, pixel cap]
    H --> G[GD decode + re-encode]
    G --> K[random 256-bit data key]
    K --> E[secretstream encrypt 64 KB chunks]
    E --> W[write .part, rename to storage_key.tuid]
    K --> WR[wrap key with IDENTITY_VERIFICATION_KEY<br/>AD = domain + key id + purpose + document uuid]
    WR --> DB[(citizen_verification_documents)]
    R[Admin GET document] --> AZ[policy viewDocument]
    AZ --> AUD[audit document_viewed]
    AUD --> DE[unwrap + decrypt + verify all tags + SHA-256]
    DE --> RESP[inline, no-store, nosniff, CSP sandbox]
```

## 9. Integration with other modules

| Module | How it is affected |
|---|---|
| Report Making (Member-4) | Uses the existing `identity_preference` (anonymous default). Only change: `verified_citizen` needs a current badge at submission; form shows a preview. |
| Public Directory | Adds one "Reporter" line computed on the server. Public API unchanged (it never had reporter fields). |
| Evidence Vault (Member-2) | Reuses `EvidenceCipher`/`EvidenceKeyring` (new optional domain parameter, default unchanged). NID files live in a different folder with a different key; no evidence route can serve them. |
| Admin Panel | New nav item, reuses `admin` middleware, layout and `admin_audit_events`. |
| Trust Score, Duplicate Detector, Moderation | Not touched. A badge never changes scores, review or moderation. |
| Offline PWA | Not touched. `identity_preference` already travels with drafts; NID upload is online-only. |
