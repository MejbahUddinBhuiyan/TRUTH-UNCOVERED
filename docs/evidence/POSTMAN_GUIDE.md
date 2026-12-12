# Postman guide – Evidence Vault API

1. Start the app: `php artisan serve --port=1350`
2. Seed demo data: `php artisan db:seed --class=ReportDemoSeeder`
3. Get a token: `php artisan report:token citizen-demo@example.test` and copy the line.
4. Find a report UUID: open http://127.0.0.1:1350/reports and copy the UUID from a report's address bar, or call `GET /api/v1/reports/my`.
5. In Postman: **Import** → `docs/evidence/EvidenceVault.postman_collection.json`.
6. Open the collection → **Variables**: set `token` and `report_uuid`. Save.
7. Run the requests top to bottom. **Upload evidence** saves `evidence_uuid` automatically.
8. For uploads, open the **Body** tab and choose a file for the `file` key (Postman cannot store files in a collection).

| Request | Expected |
|---|---|
| List evidence | 200 |
| Upload evidence | 201 (first time) |
| Upload again with same Idempotency-Key | 200, same `uuid` |
| Upload a .txt renamed .jpg | 422 |
| Show / Preview / Download | 200 |
| Any request without a token | 401 |
| Another user's evidence | 404 |
| Delete after report submission | 403 |
