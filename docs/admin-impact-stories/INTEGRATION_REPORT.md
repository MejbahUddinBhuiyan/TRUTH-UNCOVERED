# Integration report — Feature 1 (Multi-Admin Verification, Organization Assignment, Brevo Email) and Feature 2 (Impact Stories)

Assigned student ID: 22301367 · Branch: `feature/multi-admin-verification-brevo` · Base: `feature/analytics-bribe-gemini` (`cc89793`)

## How it works
* **Multiple admins**: each admin has their own account (`is_admin`); every decision, request, assignment and
  audit event stores the acting admin. No shared account and no public admin registration.
* **Concurrency**: forms carry a revision hash (status + case stage + history) or a version number. Services
  re-lock the row (`lockForUpdate`) inside a transaction, compare, and refuse outdated actions with the required
  message. Unique `active_lock` columns make a second open evidence request or second active assignment impossible
  even under parallel requests.
* **Evidence requests** reuse the existing `under_review → needs_info → under_review` lifecycle and the existing
  encrypted Evidence Vault. A response never verifies a report. When an admin resumes review, open requests become
  "Reviewed" (observer on the existing status history).
* **Rejections** record a category and optional internal note (`report_review_decisions`); the citizen only sees the
  existing review reason. Rejection never labels the reporter dishonest.
* **Organizations** are a new table, separate from reported institutions. Assignment never changes `institution_id`
  and never sends data to the organization.
* **Brevo**: a status history row or assignment queues one `email_notifications` record **after commit**
  (`DB::afterCommit`), keyed by a unique `dedupe_key`. The queued job locks the record, sends through Laravel's HTTP
  client, and classifies: 201 → accepted; 400/401/403/other 4xx → failed (no retry); 429 → retry after
  `x-sib-ratelimit-reset`; 5xx/refused connection → retry with backoff (60s, 5m, 15m, 30m, max 5 attempts);
  timeout → delivery_unknown (no resend). Emails contain no description, title, evidence, notes, IDs or full
  reference (only the last 4 characters) and link to the signed-in "My reports" page.

## Security & privacy checks
| Threat | Control |
|---|---|
| Citizen calling admin endpoints | `admin` middleware + `MultiAdminGuard::requireAdmin` (tests assert 403) |
| Citizen answering another's request | `viewCase` policy + report/request match (tests assert 403) |
| Outdated / duplicate decisions | revision/version + row locks + unique indexes (tests) |
| Internal notes leaking | not passed to citizen views/emails (tests assert absence) |
| API key leaking | only in request header; tests assert absence in DB, pages, rendered email |
| XSS | Blade `{{ }}` escaping everywhere; text email uses plain text only |
| Mass assignment | services use explicit `forceFill` of validated fields |

## Commands run in the sandbox (actual)
* `php artisan test` — results in `review/ADMIN_IMPACT_TEST_RESULTS.txt`
* `php artisan migrate` / `migrate:rollback --step=6` / `migrate --pretend` on a throw-away SQLite file
* `vendor/bin/pint --test` on all new PHP files (passed)
* `git diff --check` (clean)
* Not run: `npm run build`, Playwright browser tests, live Brevo (see `KNOWN_LIMITATIONS.md`).

## Feature 2 — Impact Stories and Documented Outcomes (branch `feature/impact-stories-outcomes`, stacked on Feature 1)
* **Documented outcome** (`case_outcomes`, one per case): recorded by one admin, verified by a different admin.
  Any edit resets it to pending and sends linked pending/approved/published stories back to Draft.
* **Lifecycle**: Draft → Pending review → Approved → Published; Pending → Changes requested → (edit) → Pending;
  Pending → Rejected; Published → (withdraw) → Draft; most states → Archived. One active story per case (`active_lock`).
* **Independent review**: the author can never approve; approval requires the reviewer's privacy confirmation and
  stores `approved_hash` = SHA-256 of all public fields. Publishing requires `status=approved` and an identical hash,
  so a manipulated request or a later edit cannot publish unreviewed text. Stale forms are refused by version.
* **Public visibility** is a single scope (`ImpactStory::publiclyVisible`): published + hash match + case still
  Action Taken/Closed and not deleted + outcome still verified. The controller re-computes the hash too. Anything
  else returns 404, so withdrawn/draft/rejected/archived stories never leak through URL, listing, related stories or metadata.
* **Privacy**: public pages never load reporter, report UUID, reference, description, evidence, internal notes or
  amounts; a backend scanner blocks submission/approval if the text contains such data. Output is Blade-escaped (XSS test).
* **Sharing/SEO**: canonical URL, meta description, Open Graph and Twitter tags only on published story pages; share
  links use URL-encoded canonical URLs; Copy link uses the Clipboard API with a fallback and visible feedback.
