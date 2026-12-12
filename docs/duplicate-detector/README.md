# AI-Powered Duplicate Report Detector

Truth Uncovered · Module 2 (Case Review and Management) · Feature 2.

When a citizen submits a report, a background job compares it with older reports using a
private Python (FastAPI) service that scores **text meaning, location and incident time**.
Laravel stores the suggested pairs. An **administrator** compares the two reports side by side and
chooses to **link** or **dismiss** them. The AI only suggests: it never publishes, rejects,
deletes, penalises or changes trust scores.

Scores are ranking signals, **not probabilities**.

## Stack
Laravel 12 (queue, HTTP client, Gate, Blade/Tailwind) · MySQL · FastAPI · Uvicorn · Sentence-Transformers
(`intfloat/multilingual-e5-small`, local CPU, pinned revision) · NumPy · Pydantic · Pytest · PHPUnit.

## Run (4 terminals, project root unless noted)
```powershell
# 1  Laravel
php artisan migrate
php artisan serve --port=1350
# 2  Queue worker (timeout must match config/duplicate_detection.php)
php artisan queue:work --timeout=80
# 3  AI service
cd ai-service ; .\.venv\Scripts\Activate.ps1 ; uvicorn app.main:app --host 127.0.0.1 --port 8001
# 4  (optional) tests
php artisan test --filter=Duplicate
cd ai-service ; python -m pytest -v
```
Admin pages: `http://127.0.0.1:1350/admin/duplicates` (admin users only; make one with
`php artisan trust:make-admin you@example.com`).

## Configuration
Laravel `.env`:
```dotenv
DUPLICATE_AI_URL=http://127.0.0.1:8001
DUPLICATE_AI_KEY=<same long random string as INTERNAL_API_KEY in ai-service/.env>
QUEUE_CONNECTION=database
```
Everything else (weights, thresholds, candidate limits, timeouts) is in `config/duplicate_detection.php`
(Laravel) and `ai-service/.env` (Python). See `ai-service/.env.example`.

## Commands
| Command | Purpose |
|---|---|
| `php artisan duplicates:analyze <uuid\|reference> [--now] [--force]` | analyse one report |
| `php artisan duplicates:backfill --limit=50 [--dry-run]` | queue never-analysed reports (hard cap 500) |
| `php artisan db:seed --class=DuplicateDemoSeeder` | fictional demo reports + one suggestion |

## Files
See `ARCHITECTURE.md`, `API_CONTRACT.md`, `MODEL_EVALUATION.md`, `TEST_REPORT.md`, `MANUAL_TESTING.md`, `INTEGRATION.md`.
