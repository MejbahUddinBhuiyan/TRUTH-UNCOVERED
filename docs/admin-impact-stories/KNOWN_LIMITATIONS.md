# Known limitations (honest list)

## Feature 1: Multi-admin verification, organization assignment, Brevo email
- **Real-browser tests were not run.** The repository's Playwright harness expects Chrome/Edge at Windows
  paths and `npm install`, which were not available in the build sandbox. Workflows A–D are covered by
  HTTP-level feature tests (`tests/Feature/MultiAdmin/EndToEndWorkflowsTest.php`) that use the real routes,
  views and encrypted Evidence Vault. Please do the manual browser checklist in `MANUAL_TESTING.md`.
- **`npm run build` was not run** in the sandbox (node packages could not be installed). New Blade files only
  use Tailwind utility classes already used elsewhere; run `npm.cmd run build` locally so Tailwind picks them up.
- **Concurrency** was tested on SQLite in memory (sequential "stale form" simulations). Row locks
  (`lockForUpdate`) and unique `active_lock` indexes are used, but true parallel MySQL/MariaDB behaviour was
  not load-tested.
- **No live Brevo call was made.** Delivery was verified only with mocked responses. "Accepted by provider"
  never means "delivered to inbox".
- A request **timeout** marks a notification `delivery_unknown` and it is not resent automatically (to avoid
  duplicate emails). An administrator can see these in Admin → Email Notifications.
- **Notification consent:** the project had no per-user email preference. Emails go only to the report owner's
  own account address (and, for evidence responses, to the requesting administrator), never to third parties.
  An opt-out setting would be a good follow-up.
- **"Report submitted" email** is sent when a report enters `submitted` through the normal status history.
- Organizations have **no login portal** and nothing is sent to them; assignment only records responsibility.
- `bootstrap/providers.php` already failed `pint --test` before these changes; it was left as is to avoid
  reformatting teammates' code.
- The verification form requires a rejection category only when the new form's `structured_decision` marker is
  sent. This keeps the existing API/tests contract for older clients.

## Feature 2: Impact Stories
- **No story images.** The spec allows a text-focused layout when media is unnecessary; no public upload path was
  added, so private evidence can never be published by mistake. Open Graph therefore has no image.
- **Social previews on localhost:** Facebook/LinkedIn/WhatsApp cannot fetch `http://127.0.0.1` pages, so previews only
  work after an authorized public deployment (then test with each platform's own preview/debug tool).
- **Withdrawn content on social platforms:** after withdrawal the old URL returns 404 in this application, but
  platforms may keep a cached preview outside our control.
- Public pages send `Cache-Control: public, max-age=0, must-revalidate`; there is no sitemap and no application cache
  for stories, so nothing else needs invalidating.
- Share URL formats (`facebook.com/sharer/sharer.php?u=`, `wa.me/?text=`, `linkedin.com/sharing/share-offsite/?url=`)
  are the widely documented public formats; they were checked by tests for correct encoding, not by opening them.
- The automatic privacy scanner catches obvious identifiers (reference, internal ID, reporter name, emails, BD phone
  numbers, long ID-like numbers, money amounts). It is a safety net; the reviewer's checklist is still required.
- Withdrawing returns a story to Draft and clears the approval, so republishing always needs a new independent review
  (chosen policy: "temporarily withdraw publication").
- Workflows E–F are HTTP-level tests (`tests/Feature/ImpactStories/EndToEndStoryWorkflowTest.php`), not browser runs.
