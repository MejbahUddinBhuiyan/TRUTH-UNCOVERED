# Encrypted Evidence Vault

**Member-2 · 22301350 · Mayharun Nesa Heya**

Functional requirement: citizens upload photos, videos and documents, link them to a report, store them in an encrypted vault, and get watermarked copies for viewing.

## What it does

| Feature | Where |
|---|---|
| Upload JPG / PNG / WEBP, PDF, MP4 / WEBM / MOV to a report | `/reports/{uuid}/evidence` (web), `POST /api/v1/reports/{uuid}/evidence` (API) |
| Real type detection from file bytes, extension match, per-type size limits | `app/Services/Evidence/FileInspector.php` |
| Streaming encryption with a fresh key per file (XChaCha20-Poly1305) | `app/Services/Evidence/EvidenceCipher.php` |
| Per-file keys wrapped by a master key kept only in `.env` | `app/Services/Evidence/EvidenceKeyring.php` |
| Watermarked view copy for photos, GPS/EXIF removed | `app/Services/Evidence/ImageWatermarker.php` |
| On-screen viewer watermark (viewer email + time) for every preview | `resources/views/evidence/partials/_viewer-watermark.blade.php` |
| Owner/admin-only access, 404 for everyone else | `app/Policies/EvidenceItemPolicy.php` |
| Chain-of-custody log of upload, view, download, delete | `evidence_access_logs` table |
| Retry-safe uploads (Idempotency-Key) | unique `(uploaded_by, idempotency_key)` |
| Integrity check and retention purge | `php artisan evidence:verify`, `php artisan evidence:purge` |
| English and Bangla UI | `lang/en/evidence.php`, `lang/bn/evidence.php` |

## Setup (after `composer install`, `.env`, database)

```powershell
php artisan evidence:key          # writes EVIDENCE_MASTER_KEY to .env (once)
php artisan migrate
php artisan db:seed --class=ReportDemoSeeder
php artisan db:seed --class=EvidenceDemoSeeder
npm run build
php artisan serve --port=1350
```

Log in as `citizen-demo@example.test` / `password`, open **My Reports**, open a report and click **Open Evidence Vault**.

## Tests

```powershell
php artisan test --filter=Evidence
```

Tests use SQLite in memory, a throw-away key and a temporary vault folder. All test files are synthetic.

## More

- `SECURITY.md` – threat model and design decisions
- `ERD.md` – tables and relationships
- `POSTMAN_GUIDE.md` – API testing
- `INTEGRATION.md` – what changed in shared files
- `DEMO_CHECKLIST.md` – what to show in the demo
- `SETUP_BN.md` – বাংলায় ধাপে ধাপে সেটআপ
