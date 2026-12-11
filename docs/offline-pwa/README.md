# Offline PWA Reporting — Truth Uncovered

Course: CSE471 | Group 7, Section 03 | Feature branch: `feature/offline-pwa-reporting`

The feature lets a citizen create a passphrase-protected local guest vault, save reports and evidence without a network connection, and later associate selected drafts with an authenticated account. Authorized synchronization creates private server drafts; explicit submission is a separate operation. Publication remains an administrator-controlled workflow.

## Local startup (Windows PowerShell)

Use PHP 8.2+, Composer, Node/npm, MySQL and the existing project's environment configuration. Use the team's sanitized `.env.example` as a starting point for a new installation; configure database and evidence keys privately. Never regenerate keys on an existing installation.

```powershell
composer install
npm.cmd ci
php artisan migrate:status
# On a configured, backed-up development database only:
php artisan migrate
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=1366
```

Open `http://127.0.0.1:1366` online initially, allow the service worker to install, then use `http://127.0.0.1:1366/offline-report.html`. A never-cached device cannot load the app for its first visit offline. Production requires HTTPS (localhost is a development secure context).

See ARCHITECTURE, API_CONTRACT, DATABASE_DESIGN, SECURITY_REVIEW, TEST_REPORT, MANUAL_TESTING and CHANGELOG in this directory. Test results reflect the reported December 11, 2026 run; outstanding checks are explicitly recorded.
