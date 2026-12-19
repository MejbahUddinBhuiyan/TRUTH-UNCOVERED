# Integration notes – Encrypted Evidence Vault (Member-2)

Built on top of `main` and the real `reports` table from the Report Making module (Member-4). The earlier development-only Report stub is **not** used any more.

## New files only (no conflicts expected)

`app/Services/Evidence/*`, `app/Exceptions/Evidence/*`, `app/Enums/Evidence*.php`, `app/Models/EvidenceItem.php`, `app/Models/EvidenceAccessLog.php`, `app/Policies/EvidenceItemPolicy.php`, `app/Http/Controllers/Web/Evidence/*`, `app/Http/Controllers/Api/V1/EvidenceController.php`, `app/Http/Requests/Evidence/*`, `app/Http/Resources/Evidence/*`, `app/Console/Commands/Evidence*.php`, `app/Providers/EvidenceServiceProvider.php`, `config/evidence.php`, two migrations dated `2026_12_05_*`, `database/factories/EvidenceItemFactory.php`, `database/seeders/EvidenceDemoSeeder.php`, `lang/{en,bn}/evidence.php`, `resources/views/evidence/*`, `routes/evidence_web.php`, `routes/evidence_api.php`, `tests/{Feature,Unit}/Evidence/*`, `docs/evidence/*`.

## Small edits to shared files

| File | Change |
|---|---|
| `routes/web.php` | one `require __DIR__.'/evidence_web.php';` at the end |
| `routes/api.php` | one `require __DIR__.'/evidence_api.php';` at the end |
| `bootstrap/providers.php` | registers `EvidenceServiceProvider` |
| `resources/views/reports/show.blade.php` | one `@include('evidence.partials._report-panel')` in the sidebar |
| `.env.example` | adds `EVIDENCE_MASTER_KEY=` and `EVIDENCE_KEY_ID=v1` |

No new Composer or npm packages. Livewire was **not** added: its temporary uploads would write plaintext files, so the upload is a plain multipart form.

## What other modules can use

- `EvidenceItem::query()->forReport($report)` – evidence of a report.
- `App\Services\Evidence\EvidenceVaultService` – store, preview, download, verify.
- A future reviewer module (Module 2) gets read access through `User::isAdmin()`, which the policy already honours.

## Team members need

```powershell
php artisan evidence:key
php artisan migrate
```

## Bug fixed in shared files (please keep)

`routes/web.php` and `routes/api.php` on `main` started with a blank line before `<?php`. PHP prints that newline on **every** request, which corrupted every binary download (the file arrived with two extra bytes in front). The blank lines are removed, and `tests/Feature/Evidence/BinaryResponseSafetyTest.php` guards against it.

The same blank first line still exists in files owned by other members: `lang/{en,bn}/home.php`, `lang/{en,bn}/reports.php`, `lang/{en,bn}/report_detail.php` and `database/migrations/2026_11_12_183138_create_offline_drafts_table.php`. They do not affect evidence downloads today, but their owners should delete that first empty line.
