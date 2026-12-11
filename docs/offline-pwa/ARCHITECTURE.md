# Architecture

## Workflow

```mermaid
flowchart TD
 A[Cached PWA shell] --> B[Unlock or create local guest vault]
 B --> C[Encrypted IndexedDB draft and attachments]
 C --> D[Reconnect and authenticate]
 D --> E[Explicit guest-to-account association]
 E --> F[Authorize private draft synchronization]
 F --> G[Laravel offline transfer service]
 G --> H[Private report and encrypted evidence in server storage]
 H --> I[Explicit final submission]
 I --> J[Admin review]
 J --> K[Separate publication approval]
```

## Components

| Component | Responsibility |
|---|---|
| `public/sw.js`, manifest, offline shells | Versioned public asset cache (v7 after UI polish); safe fallback navigation |
| `resources/js/offline/storage.js` | IndexedDB vaults, encrypted drafts, attachment persistence and revision checks |
| `association.js`, `session.js` | Selected guest copy and verified session context |
| `workspace.js`, `workspace-view.js`, `dashboard.js` | Form, draft list, search, filters, previews, lock |
| `sync.js`, `sync-panel.js` | Consent, sync status, retries and final submission controls |
| `notifications.js`, `dialogs.js`, `i18n.js` | Feedback, confirmation and bilingual UI |
| `OfflineWorkspaceController`, `OfflineWorkspaceRequest`, `EnsureOfflineCitizen` | Authenticated web-session transfer and validation |
| `OfflineWorkspaceService` | Report linkage, idempotency, revisions, attachment transfer and submission receipt |
| Existing Report and Evidence services | Normal report validation, evidence encryption and admin workflow |

Guest originals remain encrypted on the device after association. The selected copies are associated with the destination account vault; existing vault passphrases are required and cannot be overwritten by a new password. A synced private draft is not a submitted report. A submitted report is not a published public summary.

Automatic private-draft synchronization is implemented as an opt-in foreground operation while the vault is unlocked. Its reconnect trigger was not independently confirmed in the recorded manual run. No unattended key storage is promised.
