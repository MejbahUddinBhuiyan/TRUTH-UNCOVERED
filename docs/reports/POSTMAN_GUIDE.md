# Report Making API — Postman & VS Code Evidence Guide

Student ID: `22201794` (Irfath Ara Sarika) · Local Port: `1794` (`http://127.0.0.1:1794`)

## 1. Local Server & Token Setup

Start the Laravel development server on port `1794`:

```powershell
php artisan serve --port=1794
```

Seed the fictional sample data (includes `citizen-demo@example.test` and `citizen-peer@example.test`, password `password`):

```powershell
php artisan db:seed --class=TrustDemoSeeder
php artisan db:seed --class=ReportDemoSeeder
```

Generate Sanctum Bearer tokens safely (never commit tokens to Git):

```powershell
php artisan report:token citizen-demo@example.test
php artisan report:token citizen-peer@example.test
```

## 2. Import Collection in VS Code Postman Extension

1. Open the Postman extension in VS Code.
2. Click **Import** and select `docs/reports/ReportMaking.postman_collection.json`.
3. Open **Collection Variables**:
   - `base_url`: `http://127.0.0.1:1794`
   - `citizen_token`: paste token for `citizen-demo@example.test`
   - `peer_token`: paste token for `citizen-peer@example.test`

## 3. Endpoints Reference

| Action | Method & URL | Auth | Expected Status |
|---|---|---|---|
| Create Draft | `POST http://127.0.0.1:1794/api/v1/reports` | Bearer Token | `201 Created` |
| Direct Submit | `POST http://127.0.0.1:1794/api/v1/reports` (`submit: true`) | Bearer Token | `201 Created` |
| List My Reports | `GET http://127.0.0.1:1794/api/v1/reports/my` | Bearer Token | `200 OK` |
| View Report Details | `GET http://127.0.0.1:1794/api/v1/reports/{{report_uuid}}` | Bearer Token | `200 OK` |
| Update Draft | `PATCH http://127.0.0.1:1794/api/v1/reports/{{report_uuid}}` | Bearer Token | `200 OK` |
| Submit Draft | `POST http://127.0.0.1:1794/api/v1/reports/{{report_uuid}}/submit` | Bearer Token | `200 OK` |
| Duplicate Submit Guard | `POST http://127.0.0.1:1794/api/v1/reports/{{report_uuid}}/submit` | Bearer Token | `409 Conflict` |
| Delete Draft | `DELETE http://127.0.0.1:1794/api/v1/reports/{{report_uuid}}` | Bearer Token | `204 No Content` |
| Status Spoofing Guard | `POST http://127.0.0.1:1794/api/v1/reports` (`status: "verified"`) | Bearer Token | `422 Unprocessable` |
| Cross-User Access Guard | `GET http://127.0.0.1:1794/api/v1/reports/{{report_uuid}}` (using `peer_token`) | Bearer Token | `403 Forbidden` |
| Unauthenticated Guard | `GET http://127.0.0.1:1794/api/v1/reports/my` (no token) | None | `401 Unauthorized` |

## 4. Faculty Evidence Screenshot Checklist

For each tested endpoint, capture screenshots showing:
1. The VS Code editor displaying `app/Http/Controllers/Api/V1/ReportController.php` and `routes/report_api.php`.
2. The Postman request tab showing HTTP method, `http://127.0.0.1:1794/api/v1/...`, `Accept: application/json`, Bearer Authorization, and JSON body.
3. The Postman response pane showing status code (`201`, `200`, `204`, `403`, `409`, `422`) and formatted JSON payload (`uuid`, `reference`, `status`, `timeline`).
