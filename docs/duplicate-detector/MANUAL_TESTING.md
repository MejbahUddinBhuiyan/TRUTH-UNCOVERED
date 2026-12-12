# Manual testing (beginner friendly)

Keep 3 terminals open: Laravel (`php artisan serve --port=1350`), worker (`php artisan queue:work --timeout=80`), AI (`uvicorn app.main:app --host 127.0.0.1 --port 8001`).
Make an admin: register a user in the browser, then `php artisan trust:make-admin that@email`.

## 1. AI service (Postman or browser `/docs`)
1. `GET /health` → 200 `{"status":"ok"}`. 2. `GET /ready` → 200 `ready` (503 while the model loads).
3. `POST /api/v1/similarity` without header → 401. With `X-Internal-Key` → 200 and `text_similarity`.
4. `POST /api/v1/duplicates/detect` with latitude 999 → 422 and the response must NOT contain your text.
Use the Postman collection `docs/duplicate-detector/TruthUncovered-DuplicateAI.postman_collection.json` + environment file (set `internal_key`). 📸 screenshot each.

## 2. End-to-end A / B / C (all fictional)
Citizen account → create and **submit** three reports (use incident date = yesterday):
- A: category Hazard, Dhaka/Dhaka, title "Road damage near fictional market", description "A large pothole near the fictional central market has caused several road accidents."
- B: Hazard, Dhaka/Dhaka, title "Dangerous pothole beside market", description "Vehicles are having accidents because of a damaged road beside the fictional market."
- C: Bribery, Chattogram/Chattogram, title "Fictional clerk asked for a bribe", description "A clerk at a fictional city office demanded cash to approve a trade licence."

Expected: worker prints the job as DONE; `/admin/duplicates` shows an A-B suggestion (pending review); C is not listed as a strong duplicate.
Check `/admin/duplicates/status`: runs for A, B, C completed. 📸 dashboard, compare page, status page.
Then: Compare A-B → write a reason ≥ 10 chars → **Confirm & link duplicate** → both reports still exist and unchanged; history shows your action. 📸
Run `php artisan db:seed --class=DuplicateDemoSeeder` for extra fictional data; dismiss another suggestion with a reason. 📸

## 3. Failure and recovery
1. Stop uvicorn. Submit a new report → submission still succeeds. Status page shows **Failed / AI service unavailable** (after the worker's retries).
2. Start uvicorn. Click **Retry analysis** → state becomes Completed. 📸
3. Stop the worker, submit a report, start the worker → it is processed.
4. `php artisan duplicates:analyze <reference> --now` twice → second run adds no new rows.
5. Open the same pair in two browsers as two admins: decide in the first, then in the second → second gets "already reviewed", first decision kept.

## 4. Security
- Logged out: open `/admin/duplicates` → redirected to login. Citizen account: → 403.
- Put `<script>alert(1)</script>` in a report title → it shows as text, no popup.
- Browser dev-tools: no request goes to port 8001.

## 5. Language and mobile
Switch to বাংলা with the site toggle: dashboard, compare, status, buttons, dialogs and messages are Bangla; report text is not translated.
Resize to ~375px (or use a phone): filters stack, tables scroll sideways, buttons stay tappable. 📸

## 6. Bangla / cross-language / no GPS
Submit B in Bangla ("বাজারের পাশে বিপজ্জনক রাস্তা | …ভাঙা রাস্তার কারণে গাড়ি দুর্ঘটনায় পড়ছে।") and an English twin; leave latitude/longitude empty on one. Record what scores you actually get in TEST_REPORT.md.
