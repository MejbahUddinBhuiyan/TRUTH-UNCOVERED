# System Architecture — Fraud & Spam Moderation

## 1. High-Level Component Architecture

```mermaid
flowchart LR
    Citizen["Citizen Browser / Sanctum Client"] -->|"POST /reports/{ref}/flags"| RateLimit["throttle:moderation-flags"]
    RateLimit --> FlagCtrl["ReportFlagController (Web & API V1)"]
    FlagCtrl --> FormReq["StoreReportFlagRequest"]
    FormReq --> FlagSvc["ReportFlagService"]
    FlagSvc --> OffenderSvc["RepeatOffenderService"]
    FlagSvc --> QueueSvc["ModerationQueueService"]
    FlagSvc --> DB[("MySQL / SQLite")]

    Admin["Admin Browser / Sanctum Client"] -->|"GET/POST /admin/moderation/*"| AdminGuard["auth + admin + can:manage-moderation"]
    AdminGuard --> AdminCtrls["ModerationDashboardController\nFlaggedReportController\nOffenderManagementController\nModerationAdminController"]
    AdminCtrls --> DecisionSvc["ModerationDecisionService"]
    AdminCtrls --> OffenderSvc
    DecisionSvc --> VisibilitySvc["ReportVisibilityService"]
    DecisionSvc --> Audit["AdminAuditEvent"]
    DecisionSvc --> Notify["Private DB Notifications"]
    VisibilitySvc --> PublicScope["PublicCaseSummary::scopePubliclyVisible()"]
```

## 2. Use Case Diagram

```mermaid
flowchart TD
    Visitor["Guest Visitor"]
    Citizen["Authenticated Citizen"]
    Admin["Administrator / Moderator"]

    Visitor --> UC_Login["Sign in before flagging"]
    Citizen --> UC_Flag["Flag eligible public report"]
    Citizen --> UC_Notice["View private moderation warnings & restrictions"]
    Citizen --> UC_Draft["Edit drafts while reporting restriction is active"]

    Admin --> UC_Queue["Inspect Moderation Dashboard & Filtered Queue"]
    Admin --> UC_Review["Start Review & Inspect Flag Distribution + Signals"]
    Admin --> UC_Hide["Hide / Restore Public Report Visibility"]
    Admin --> UC_Dismiss["Dismiss Unsupported Flags / Moderation Case"]
    Admin --> UC_Offender["Inspect Repeat-Offender File & Confirm Violations"]
    Admin --> UC_Sanction["Issue Warning or Temporary Restriction / Revoke Early"]
```

## 3. Activity Flow: Citizen Flagging to Moderation Queue

```mermaid
flowchart TD
    Start(["Citizen submits flag"]) --> RestrictCheck{"Active flagging restriction?"}
    RestrictCheck -->|Yes| Err403["Return HTTP 403 FLAGGING_RESTRICTED"]
    RestrictCheck -->|No| Eligible{"Publicly visible & non-author?"}
    Eligible -->|No| ErrAvail["Return 404 or 403 SELF_FLAG_FORBIDDEN"]
    Eligible -->|Yes| Dup{"Existing active flag?"}
    Dup -->|Yes| Err409["Return HTTP 409 DUPLICATE_FLAG"]
    Dup -->|No| Store["Insert report_flags row with active_lock_token"]
    Store --> Threshold{"Urgent reason OR distinct eligible flags >= 3?"}
    Threshold -->|No| EndPending(["Flag stored; report visibility unchanged"])
    Threshold -->|Yes| ActiveCase{"Existing unresolved moderation_case?"}
    ActiveCase -->|Yes| UpdateCase["Update eligible_flag_count & promote priority if higher"]
    ActiveCase -->|No| CreateCase["Create pending_review moderation_case & AdminAuditEvent"]
    UpdateCase --> EndQueued(["Queued for human review; NEVER auto-hidden"])
    CreateCase --> EndQueued
```

## 4. Sequence Diagram: Administrative Decision & Visibility Update

```mermaid
sequenceDiagram
    actor Admin
    participant C as FlaggedReportController
    participant D as ModerationDecisionService
    participant V as ReportVisibilityService
    participant DB as Database Transaction
    participant N as Notification / Audit

    Admin->>C: POST /admin/moderation/cases/{uuid}/decide (action, reason, version)
    C->>D: decide(case, admin, action, reason, version)
    D->>DB: lockForUpdate() ModerationCase & Report
    alt version != locked.version
        D-->>C: throw ModerationException 409 STALE_MODERATION_CASE
    else version matches
        opt action == hide_report or restore_report
            D->>V: hide() / restore()
            V->>DB: update reports.moderation_visibility
        end
        D->>DB: update report_flags (active_lock_token = null) & moderation_cases
        D->>DB: insert moderation_decisions & admin_audit_events
        D->>N: notify report author (if hidden/restored)
        D-->>C: ModerationDecision
    end
```

## 5. Moderation Case Lifecycle State Diagram

```mermaid
stateDiagram-v2
    [*] --> pending_review: Distinct flags >= 3 OR urgent flag
    pending_review --> under_review: Admin starts review / leaves pending
    pending_review --> resolved: Uphold flags or Hide report
    pending_review --> dismissed: Dismiss unsupported flags or case
    under_review --> resolved: Uphold flags or Hide report
    under_review --> dismissed: Dismiss unsupported flags or case
    resolved --> resolved: Restore hidden report visibility
```

## 6. Repeat-Offender Escalation Flow

```mermaid
flowchart LR
    Confirm["Admin explicitly sets confirm_violation=true on upheld/hidden decision"] --> Window["Count distinct cases in 90-day window (not overturned)"]
    Window --> Level1["1 violation -> warning_recommended"]
    Window --> Level2["2 violations -> elevated_review"]
    Window --> Level3["3+ violations -> repeat_offender_review"]
    Level1 & Level2 & Level3 --> Human["Human Admin reviews Offender Details page"]
    Human --> Action["Issue Warning / Temporary Reporting Restriction / Temporary Flagging Restriction"]
    Action --> Revoke["Optional audited early revocation"]
```
