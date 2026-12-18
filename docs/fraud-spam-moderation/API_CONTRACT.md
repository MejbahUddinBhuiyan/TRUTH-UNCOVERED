# REST API v1 Contract — Fraud & Spam Moderation

- **Local Base URL:** `http://127.0.0.1:1794`
- **Authentication:** Laravel Sanctum Bearer Token (`Authorization: Bearer <token>`)
- **Required Headers:**
  - `Accept: application/json`
  - `Content-Type: application/json`

---

## 1. Submit Report Flag (Citizen)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/reports/{reportIdentifier}/flags`
- **HTTP Method:** `POST`
- **Authorization:** Authenticated Sanctum User (Citizen or Admin; cannot be report author)
- **Rate Limit:** Configured per hour per user (`moderation.flag_rate_limit_per_hour`, default `5`)
- **Request Body:**
```json
{
  "reason": "misleading_information",
  "additional_details": "Optional explanation up to 1000 characters."
}
```
- **Supported Reasons:** `suspected_false_information`, `misleading_information`, `spam_or_irrelevant`, `harassment_or_abuse`, `hate_speech`, `exposure_of_personal_info`, `inappropriate_content`, `suspected_duplicate`, `other`
- **Responses:**
  - `201 Created`:
    ```json
    {
      "message": "Your concern has been submitted for moderation review.",
      "data": {
        "reason": "misleading_information",
        "reason_label": "Misleading information",
        "review_status": "pending",
        "created_at": "2026-12-12T07:00:00+00:00"
      }
    }
    ```
  - `401 Unauthorized`: Unauthenticated request
  - `403 Forbidden` (`SELF_FLAG_FORBIDDEN` or `FLAGGING_RESTRICTED`): Author self-flagging or active flagging restriction
  - `404 Not Found` (`REPORT_UNAVAILABLE`): Draft, unpublished, non-existent, or moderation-hidden report
  - `409 Conflict` (`DUPLICATE_FLAG`): Citizen already has an active pending flag on this report
  - `422 Unprocessable Entity`: Invalid reason code or details exceeding 1000 characters
  - `429 Too Many Requests`: Hourly flag rate limit reached

---

## 2. Check Own Flag Status (Citizen)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/reports/{reportIdentifier}/flag-status`
- **HTTP Method:** `GET`
- **Authorization:** Authenticated Sanctum User
- **Response (`200 OK`):**
```json
{
  "data": {
    "has_flagged": true,
    "flag": {
      "reason": "misleading_information",
      "reason_label": "Misleading information",
      "review_status": "pending",
      "created_at": "2026-12-12T07:00:00+00:00"
    }
  }
}
```

---

## 3. List Moderation Queue (Admin)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/admin/moderation/queue`
- **HTTP Method:** `GET`
- **Authorization:** Authenticated Sanctum Admin (`is_admin = true`, `can:manage-moderation`)
- **Query Parameters:** `priority` (`normal|high|urgent`), `status` (`pending_review|under_review|resolved|dismissed`), `page`
- **Response:** `200 OK` (paginated cases) or `403 Forbidden` for non-admin citizens.

---

## 4. View Moderation Case Details (Admin)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/admin/moderation/cases/{caseUuid}`
- **HTTP Method:** `GET`
- **Authorization:** Authenticated Sanctum Admin
- **Response (`200 OK`):** Case metadata, sanitized report summary, anonymized flag details, and moderation decisions.

---

## 5. Start Moderation Case Review (Admin)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/admin/moderation/cases/{caseUuid}/start-review`
- **HTTP Method:** `POST`
- **Request Body:** `{ "version": 1 }`
- **Response (`200 OK` / `409 Conflict` `STALE_MODERATION_CASE`)**

---

## 6. Record Administrative Decision (Admin)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/admin/moderation/cases/{caseUuid}/decide`
- **HTTP Method:** `POST`
- **Request Body:**
```json
{
  "action": "hide_report",
  "reason": "Confirmed spam submission after manual inspection of report records.",
  "version": 2,
  "confirm_violation": true,
  "violation_scope": "report_author"
}
```
- **Supported Actions:** `uphold_flags`, `dismiss_flags`, `dismiss_case`, `hide_report`, `restore_report`, `leave_pending`
- **Response (`201 Created` / `409 Conflict` / `422 Unprocessable Entity`)**

---

## 7. List Repeat Offenders (Admin)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/admin/moderation/offenders`
- **HTTP Method:** `GET`
- **Query Parameters:** `search`, `status` (`restricted|recommended`), `page`

---

## 8. Issue User Warning or Restriction (Admin)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/admin/moderation/offenders/{userId}/actions`
- **HTTP Method:** `POST`
- **Request Body:**
```json
{
  "action": "temporary_reporting_restriction",
  "duration_days": 7,
  "reason": "Proportionate 7-day cooldown following three confirmed spam violations."
}
```
- **Supported Actions:** `warning`, `temporary_reporting_restriction`, `temporary_flagging_restriction`

---

## 9. Revoke Active Restriction Early (Admin)

- **Endpoint URL:** `http://127.0.0.1:1794/api/v1/admin/moderation/actions/{actionId}/revoke`
- **HTTP Method:** `POST`
- **Request Body:**
```json
{
  "reason": "Lifting temporary restriction early after administrator appeal review."
}
```
