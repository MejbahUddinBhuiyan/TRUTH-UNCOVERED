# Offline workspace API contract

Base path: `/reports/offline-api`. These are session-authenticated Laravel web routes, not replacements for the legacy API v1 routes. Send JSON acceptance headers and the session CSRF token on mutation requests. Do not expose tokens in logs or examples.

| Method | Suffix | Input |
|---|---|---|
| GET | `/context` | Session context; response contains `owner` (citizen ID string or null), `role`, `csrf_token` |
| POST | `/drafts/sync` | `owner`, `client_uuid`, `client_version`, `expected_server_version` (nullable), `sync_authorized`, `payload`, `attachments` manifest |
| GET | `/drafts/{clientUuid}` | `owner`; response wraps server draft in `data` |
| POST | `/drafts/{clientUuid}/attachments/{attachmentId}` | Multipart `owner`, `client_version`, `file` |
| POST | `/drafts/{clientUuid}/submit` | `owner`, `client_version`, `confirmed` |

The supplied owner is checked against the actual authenticated citizen; it is not an authentication credential. Administrators and guests cannot perform citizen transfers. IDs in route placeholders are UUIDs. Sync and upload return HTTP 201 on creation/upload, otherwise 200 for successful replay or update. Responses are private/no-store. Invalid data returns 422 with code `INVALID_DATA`, message and errors. Auth, ownership, conflict, CSRF and rate-limit errors must not be treated as success. Check actual controller, middleware and service for the complete error and receipt schema.

Payload allowlist: `title`, `description`, `category`, `incident_date`, `incident_time`, `division`, `district`, `upazila_or_location`, `institution_id`, `institution_name`, `identity_preference`. Incident date must not be in the future. Attachment manifest entries: `id`, `name`, `type`, `size`, `sha256`. Up to 20 files and 32 MiB combined; per-type limits: supported raster images 10 MiB, PDF 20 MiB, supported videos 32 MiB. Existing evidence service restrictions also apply.

Source of truth: `routes/offline_web.php`, `app/Http/Requests/OfflineWorkspaceRequest.php`, `app/Http/Controllers/Web/OfflineWorkspaceController.php`, `app/Services/OfflineWorkspaceService.php`.
