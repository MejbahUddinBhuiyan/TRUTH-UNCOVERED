# API and route contract

All web routes use session auth and CSRF. Ids in URLs are UUIDs. Errors never include file paths or stack traces.

## Citizen web

| Method | Route | Purpose |
|---|---|---|
| GET | `/citizen/verification` | Status page |
| GET | `/citizen/verification/create` | Request form (redirects if not eligible) |
| POST | `/citizen/verification` | multipart: `nid_image`, `consent=1` · throttle 5 / 10 min |
| POST | `/citizen/verification/{uuid}/cancel` | Cancel own **pending** request |

## Admin web (`auth` + `admin` middleware)

| Method | Route | Body |
|---|---|---|
| GET | `/admin/citizen-verification` | query: `search, status, from, to, sort=oldest\|newest, page` |
| GET | `/admin/citizen-verification/{uuid}` | |
| GET | `/admin/citizen-verification/{uuid}/document` | returns image, `Cache-Control: no-store`, audited |
| POST | `.../{uuid}/start-review` | `version` |
| POST | `.../{uuid}/approve` | `version, review_confirmed=1, checklist[]=readable,document_visible,suitable,consistent,no_issue, note?` |
| POST | `.../{uuid}/reject` | `version, reason (unreadable_image\|incomplete_document\|unsupported_document\|information_mismatch\|other), citizen_feedback (10–500), internal_note?` |
| POST | `.../{uuid}/revoke` | `version, reason (10–1000), confirm=1` |

## Citizen REST API (Sanctum Bearer token)

Token: `php artisan report:token citizen-a@example.test`

### GET `/api/v1/citizen/verification` → 200
```json
{"data":{"verified_citizen":false,"verified_at":null,"current_request":null}}
```

### POST `/api/v1/citizen/verification` (multipart/form-data)
Fields: `nid_image` (file, JPEG/PNG, ≤ 5 MB), `consent` = `1`.
201:
```json
{"data":{"uuid":"…","reference":"TU-VER-000004","status":"pending","status_label":"Pending review","submitted_at":"…","reviewed_at":null,"rejection_reason":null,"citizen_feedback":null,"revoked_at":null,"cancelled_at":null},"message":"Your verification request was received and is waiting for review."}
```

### POST `/api/v1/citizen/verification/{uuid}/cancel` → 200 (`status: cancelled`)

## Status codes

| Code | When |
|---|---|
| 401 | API without token |
| 403 | non-admin on admin routes; self-review; cancelling a non-pending request |
| 404 | another citizen's request (existence hidden) |
| 409 | active request exists, already verified, invalid transition, stale version, document missing or failed integrity |
| 422 | validation: missing/invalid image, consent, reason, checklist |
| 503 | `IDENTITY_VERIFICATION_KEY` missing or storage failure (nothing saved) |

Error body (API): `{"message":"…","errors":{"field":["…"]}}`. Web forms redirect back with the same message.
