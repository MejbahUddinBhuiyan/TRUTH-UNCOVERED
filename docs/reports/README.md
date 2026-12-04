# Truth Uncovered — Report Making Module (CSE471 Group 7)

Assigned Module: **Report Making** (Module 1, Member-4 — Irfath Ara Sarika, Student ID: `22201794`, Branch: `sarika_22201794`, Local Port: `1794`).

## Local Setup (Windows PowerShell + MySQL)

1. **Install dependencies** (if starting from a fresh clone):
   ```powershell
   composer install
   npm install
   ```
2. **Configure environment**:
   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```
   Update `.env`:
   ```dotenv
   APP_NAME="Truth Uncovered"
   APP_URL=http://127.0.0.1:1794
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=truth_uncovered_reports_dev
   DB_USERNAME=root
   DB_PASSWORD=YOUR_MYSQL_PASSWORD_IF_SET
   ```
3. **Create the MySQL database**:
   ```sql
   CREATE DATABASE truth_uncovered_reports_dev
   CHARACTER SET utf8mb4
   COLLATE utf8mb4_unicode_ci;
   ```
4. **Run migrations and fictional demo seeders**:
   ```powershell
   php artisan migrate
   php artisan db:seed --class=TrustDemoSeeder
   php artisan db:seed --class=ReportDemoSeeder
   ```
5. **Build frontend assets & run local server**:
   ```powershell
   npm run build
   php artisan serve --port=1794
   ```
6. **Verify routes, tests, and formatting**:
   ```powershell
   php artisan route:list --path=reports
   php artisan migrate:status
   php artisan test
   vendor\bin\pint --test
   ```
