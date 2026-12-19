# Architecture

## Responsibility map
| Piece | Responsibility |
|---|---|
| `ReportDuplicateObserver` | After the DB commit of a report that just became *submitted* (or whose comparable content changed) dispatch the job. Wrapped in try/catch: queue problems never break submission. No edit to `ReportService`. |
| `DetectDuplicateReportsJob` | Unique per report (`ShouldBeUnique`), 3 tries, backoff 30/120/300 s, timeout 80 s. |
| `DuplicateDetectionService` | Run row (idempotent by content fingerprint), call AI, validate, store pairs, never overwrite human decisions. |
| `CandidateReportService` | Bounded, indexed candidate selection (date window, region/bounding box, limit 50). |
| `FastApiClient` | Server-to-server HTTP with `X-Internal-Key`, timeouts, retries, strict response validation, safe error codes. |
| `ReportPayload` | The only fields sent out (no names, emails, user ids, references, evidence). |
| `DuplicateReviewService` | Confirm / dismiss / leave pending inside a row-locked transaction + audit event + link row. |
| `DuplicateReportController` + Blade | Dashboard, compare page, decision, detection status, retry. |
| FastAPI `ai-service/app` | Embeddings, cosine, Haversine, area and time similarity, hybrid score, reason codes. |

## System architecture
```mermaid
flowchart LR
  C[Citizen browser] -->|submit report| L[Laravel app]
  L -->|commit| DB[(MySQL)]
  L -->|dispatch after commit| Q[(jobs table)]
  W[Queue worker] --> Q
  W -->|candidates + report only, X-Internal-Key| F[FastAPI 127.0.0.1:8001]
  F --> M[Local multilingual-e5-small]
  F -->|scores + reason codes| W
  W -->|validated pairs| DB
  A[Admin browser] -->|/admin/duplicates| L
  L --> DB
```

## Sequence
```mermaid
sequenceDiagram
  participant Cz as Citizen
  participant La as Laravel
  participant My as MySQL
  participant Wk as Queue worker
  participant Fa as FastAPI
  Cz->>La: Submit report
  La->>My: Save (status=submitted) + commit
  La-->>Cz: Confirmation (no waiting for AI)
  La->>My: Queue DetectDuplicateReportsJob (after commit)
  Wk->>My: Pick candidates (date window, region, limit)
  Wk->>Fa: POST /api/v1/duplicates/detect
  Fa-->>Wk: ranked matches + reason codes
  Wk->>Wk: Validate response, drop unknown ids
  Wk->>My: Upsert pending pairs (canonical order)
```

## Detection workflow / activity
```mermaid
flowchart TD
  S[Report submitted] --> E{Detection enabled and report eligible?}
  E -- no --> X[Run: skipped]
  E -- yes --> R{Completed run for same content?}
  R -- yes --> Y[Return, nothing duplicated]
  R -- no --> K[Select candidates]
  K --> N{Any candidates?}
  N -- no --> D0[Run: completed, 0 matches]
  N -- yes --> P[Call FastAPI]
  P -- error --> Fl[Run: failed + safe code, job retries with backoff]
  P -- ok --> V{Response valid?}
  V -- no --> Fl
  V -- yes --> St[Store pending pairs; keep existing human decisions]
  St --> D1[Run: completed]
  D1 --> Ad[Admin reviews: link / dismiss / leave pending]
```

## Use cases
```mermaid
flowchart LR
  Admin((Administrator)) --> U1[View suggestions dashboard]
  Admin --> U2[Compare two reports]
  Admin --> U3[Confirm and link duplicate]
  Admin --> U4[Dismiss suggestion]
  Admin --> U5[View detection status and retry failed]
  Citizen((Citizen)) --> U6[Submit report]
  U6 -.triggers.-> Sys((AI service))
  Sys --> U1
```

## Database (ER)
```mermaid
erDiagram
  reports ||--o{ duplicate_detection_runs : "analysed by"
  reports ||--o{ duplicate_report_matches : "report_a_id"
  reports ||--o{ duplicate_report_matches : "report_b_id"
  duplicate_detection_runs ||--o{ duplicate_report_matches : "found by"
  duplicate_report_matches ||--o| duplicate_report_links : "confirmed as"
  duplicate_report_matches ||--o{ duplicate_review_events : "audited by"
  users ||--o{ duplicate_report_matches : reviewed_by
  users ||--o{ duplicate_review_events : admin_id
  users ||--o{ duplicate_report_links : linked_by
  duplicate_detection_runs { bigint id; bigint report_id; char input_fingerprint; string processing_status; int attempt_count; string safe_error_code }
  duplicate_report_matches { bigint id; bigint report_a_id; bigint report_b_id; decimal text_similarity; decimal location_similarity; decimal time_similarity; decimal overall_similarity; json match_reason_codes; string review_status }
  duplicate_report_links { bigint id; bigint report_a_id; bigint report_b_id; bigint match_id; bigint linked_by; text note }
  duplicate_review_events { bigint id; bigint match_id; bigint admin_id; string action; string from_status; string to_status }
```
Normalisation: scores/decisions live on the pair (one row per unordered pair); runs are per report+content;
the link and the audit trail are separate tables (3NF: no repeated report data). Existing `reports`,
`users` and evidence tables are reused unchanged.

Integrity rules: `UNIQUE(report_a_id, report_b_id)` + `report_a_id < report_b_id` (model guard everywhere,
MySQL `CHECK`) prevent A-B/B-A rows and self-matches; `UNIQUE(report_id, input_fingerprint)` makes reruns idempotent.

## Scoring
`overall = 0.70·text + 0.20·location + 0.10·time` (weights are **initial engineering assumptions**, configurable).
Missing signal: remaining weights re-normalised, then ×0.90 per missing signal (lower certainty, never a "perfect match").
Text cosine is rescaled `clamp((cos − floor)/(1 − floor), 0, 1)` because E5 cosines are compressed (floor default 0.70, **tune with the evaluation script**).
Bands (lower bound inclusive): ≥ 0.85 high · ≥ 0.70 possible · < 0.70 lower.
A suggestion also needs text similarity ≥ 0.60, so nearby GPS alone never recommends a duplicate.
Category is shown as a supporting reason code only (citizens pick categories inconsistently).

## Security boundaries
Browser never talks to FastAPI. FastAPI binds to 127.0.0.1, needs `X-Internal-Key` (constant-time compare),
limits body size and candidate count, never logs or echoes report text, has no CORS. Laravel routes need
`auth` + `can:review-duplicates` (admin). Decisions are CSRF-protected, throttled, row-locked.
