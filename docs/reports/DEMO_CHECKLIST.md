# Report Making — Final Demonstration Checklist

1. **MySQL Database Setup**
   - Ensure MySQL is running and create `truth_uncovered_reports_dev` (`utf8mb4_unicode_ci`).
   - Configure `.env` with `APP_URL=http://127.0.0.1:1794` and your MySQL credentials.
   - Run `php artisan migrate` and `php artisan db:seed --class=TrustDemoSeeder` and `php artisan db:seed --class=ReportDemoSeeder`.
2. **Start Application & Build Assets**
   - `npm run build`
   - `php artisan serve --port=1794`
3. **Browser Walkthrough (`http://127.0.0.1:1794`)**
   - Log in as `citizen-demo@example.test` / `password` (or register a new citizen account).
   - Visit Dashboard -> see Draft & Submitted counters and Report Making shortcuts.
   - Open **Report incident** (`/reports/create`), verify dynamic Bangladesh division -> district dropdown, save an incomplete draft, then edit & submit to confirm `TU-REP-2026-XXXXXX` on the confirmation page.
   - Open **My reports** (`/reports`), test search, category/status filters, pagination, and **View Details** timeline.
   - Toggle **EN / বাংলা** to demonstrate full bilingual support.
   - Visit **Public reports** (`/public-reports`) and confirm private citizen submissions do NOT appear publicly.
4. **Postman API Verification**
   - Generate tokens with `php artisan report:token citizen-demo@example.test` and `php artisan report:token citizen-peer@example.test`.
   - Run `docs/reports/ReportMaking.postman_collection.json` against `http://127.0.0.1:1794`.
5. **Automated Quality Checks**
   - `php artisan route:list --path=reports`
   - `php artisan test`
   - `vendor\bin\pint --test`
   - `npm run build`
