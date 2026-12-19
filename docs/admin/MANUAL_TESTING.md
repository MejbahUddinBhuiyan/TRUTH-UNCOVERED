# Admin panel manual testing

Use **http://127.0.0.1:1366**. Automated checks do not replace these browser checks. This guide is a handoff; completed manual browser testing must be recorded separately.

## Keep the current workspace intact

Use the existing `.env`, database, administrator account, and evidence keys. Do not reset data, run demonstration seeders, replace keys, or change existing real reports for this review. Keep any downloaded synthetic test evidence outside the source archive. Use a citizen session in a separate browser profile or private window so switching roles does not replace the administrator session.

If the local server is already running, keep using it. Otherwise, from the project directory start:

```powershell
php artisan serve --host=127.0.0.1 --port=1366
```

The new database migrations must have been applied before opening the new workspaces. Check migration status first. Apply only the reviewed pending migrations with the normal additive migration command; retain the existing database and keys. See [IMPLEMENTATION.md](IMPLEMENTATION.md) for the migration list and implementation record.

## Fresh extracted source ZIP only

Use this section only in a new review directory with its own empty database. Do not copy these setup steps over the working project. The source ZIP intentionally contains no local account credentials, application keys, private evidence, installed dependencies, or database data. Stop the previous review server before starting this copy on port 1366 so the browser opens the intended project.

1. Install/use PHP 8.2+, Composer, Node/npm, and MySQL. PHP needs the extensions used by the project, including PDO MySQL, PDO SQLite for isolated tests, sodium, fileinfo, mbstring, and GD for image previews. Start MySQL through the local development environment.
2. Extract the source into a separate directory. Copy the configuration template only when that fresh directory has no `.env`:

   ```powershell
   Copy-Item .env.example .env
   composer install
   npm.cmd ci
   ```

3. Create a separate empty MySQL database, for example `truth_uncovered_admin_review`. Edit the fresh `.env`: set `APP_ENV=local`, `APP_URL=http://127.0.0.1:1366`, `DB_CONNECTION=mysql`, that separate database name, the correct local MySQL host/port, and your own local database credentials. Do not point it at the existing project database. No database dump is needed.
4. Generate keys only for this fresh empty copy, then inspect and apply its migrations:

   ```powershell
   php artisan key:generate
   php artisan evidence:key
   php artisan config:clear
   php artisan migrate:status
   php artisan migrate --pretend
   php artisan migrate
   npm.cmd run build
   php artisan test --filter=DatabaseIsolationTest
   php artisan test
   php artisan serve --host=127.0.0.1 --port=1366
   ```

   An empty database may report that the migration table does not yet exist before its first migration. PHPUnit must use SQLite `:memory:` as configured in `phpunit.xml`; it must not use the MySQL development database. Keep the newly generated keys private and retain them for any evidence created in this review copy.
5. Register your own review account at [Register](http://127.0.0.1:1366/register), choosing your own password. Promote that existing account locally using the existing command, substituting its registered email:

   ```powershell
   php artisan trust:make-admin "<your registered review account email>"
   ```

   Log out and log in again. Public registration alone must produce an ordinary citizen account. Register a second fictional citizen account for report submission. No default administrator password is supplied, and no seeder is required.

## Prepare fictional test reports

In the citizen session open [Create report](http://127.0.0.1:1366/reports/create). Use category **Hazard**, division/district **Dhaka**, a past incident date such as **2026-12-01**, and location **Fictional Test Block**. Use only invented places and statements. For example:

> Synthetic university review example. An invented damaged sign is described for testing. No real person, institution, or allegation is involved.

Create separate reports so terminal decisions do not block other scenarios:

| Short name | Suggested title | Intended path |
|---|---|---|
| PrivateDraft | Fictional QA Private Draft | Leave as draft; attach one synthetic file if useful. |
| InfoCycle | Fictional QA Information Cycle | Submitted → Under Review → Needs Info → Under Review → Verified. |
| VerifyPublish | Fictional QA Public Safety Notice | Verify, then exercise publication gates and hiding. |
| Reject | Fictional QA Rejected Example | Under Review → Rejected; leave terminal. |
| Lifecycle | Fictional QA Case Progress | Verify → Action Taken → Closed. |

Save each draft, upload a small self-created JPEG/PNG or a PDF containing only “Fictional evidence for university testing,” then submit all except PrivateDraft. Do not rename executable content to simulate a document. Record each report's generated **reference** and **UUID** from its report link. Keep a small table of these values locally; use the actual UUID/reference in the URLs below.

## Pages and URL patterns

| Purpose | Exact local URL or pattern |
|---|---|
| Login / registration | `http://127.0.0.1:1366/login` / `http://127.0.0.1:1366/register` |
| Admin dashboard | `http://127.0.0.1:1366/admin/dashboard` |
| Verification queue / report | `http://127.0.0.1:1366/admin/reports` / `http://127.0.0.1:1366/admin/reports/{UUID}` |
| Evidence review / report evidence | `http://127.0.0.1:1366/admin/evidence` / `http://127.0.0.1:1366/admin/evidence/{UUID}` |
| Existing authorized vault | `http://127.0.0.1:1366/reports/{UUID}/evidence` |
| Publication queue / review | `http://127.0.0.1:1366/admin/publication` / `http://127.0.0.1:1366/admin/publication/{UUID}` |
| Audit logs | `http://127.0.0.1:1366/admin/audit` |
| Existing trust management | `http://127.0.0.1:1366/admin/trust` |
| Citizen report list / report | `http://127.0.0.1:1366/reports` / `http://127.0.0.1:1366/reports/{UUID}` |
| Public directory / summary | `http://127.0.0.1:1366/public-reports` / `http://127.0.0.1:1366/public-reports/{REFERENCE}` |
| Public API summary | `http://127.0.0.1:1366/api/v1/public/reports/{REFERENCE}` |
| Main website | `http://127.0.0.1:1366/` |

Replace braces and their contents; UUIDs are not numeric database IDs. Logout is the **Logout** button, which submits a protected POST form.

## Browser checklist

1. **Login, logout, and roles.** Log in as the administrator; expect `/admin/dashboard`. Logout and check that protected pages redirect to `/login`. Log in as the fictional citizen and open each admin URL above; expect access denied. The citizen must still reach their own dashboard and reports.
2. **Dashboard accuracy.** Reopen the administrator dashboard. Check status counts against queue filters, recent submissions, recent decisions, recently updated reports, and evidence/publication workload links. PrivateDraft must not appear in admin totals or recent items. An evidence count means reports with evidence, not an annotation-based “reviewed” count.
3. **Queue search and filters.** Search a generated reference and a title fragment at `/admin/reports`. Combine status/category/division filters, try each sorting option, then reset. The matching records and ordering should be correct. PrivateDraft must remain excluded.
4. **Pagination and empty results.** If the review database has more than 15 submitted reports, check page 2 and retained filters. If needed, create additional fictional reports through the citizen form; do not seed or alter real data. Search a nonexistent reference and expect a useful empty state. Repeat pagination checks for evidence/publication lists when enough matching fixtures exist.
5. **Report details and privacy.** Open InfoCycle. Check reference, title, category, location, description, dates, current status, evidence link, and history. Open `/admin/reports/{PrivateDraft UUID}` directly; expect 404. The assessment notice must explain that internal verification is not a legal finding and does not publish a report.
6. **Secure evidence.** Use Evidence Review, then the secure preview/custody link. Preview the synthetic image/PDF and download its original through the existing vault controls. Expect a watermark where supported and new custody entries identifying the viewer and action. The downloaded synthetic original should match the uploaded file. No administrator edit/upload/delete controls should alter another citizen's submitted original.
7. **Evidence workspace filters.** At `/admin/evidence`, search reference/title and combine report status and evidence type. Check item count, types, latest upload date, report/vault links, and empty state. Reports without evidence and PrivateDraft must not appear. An ordinary unrelated citizen must not open another report's vault/preview/download links. No separate evidence-review annotations are implemented.
8. **Start verification.** On InfoCycle select Start Review and write a fictional reason of 10–2000 characters. Save; expect Under Review, localized success feedback, and one new history entry with the administrator and timestamp. A blank/four-character reason should be rejected; it must not add history.
9. **Information cycle.** On InfoCycle choose Request More Information with a reason, then Resume Review with another reason. Expect Needs Info → Under Review and separate history entries. Check the owner's citizen report page for the same statuses. Do not expect a new messaging/notification system from this admin change.
10. **Verify without publishing.** Verify InfoCycle and VerifyPublish using the permitted workflow and reasons. The initial verification form must offer no further verification decision afterward. Public web/API URLs for both references must still return 404 until explicit publication. Check that reporter identity, private description, notes, and evidence remain absent from the public directory.
11. **Reject separately.** Start review of Reject, then reject it with an explanation. Expect one entry for each step and no further initial verification actions. It must remain private. Do not reuse this terminal report for the verification/publication scenarios.
12. **Stale forms and repeats.** Before a decision on a still-eligible fictional report, open its details in two administrator tabs. Save a change in tab A; submit tab B's older form. Expect a stale/invalid decision error, no overwritten state, and no extra successful-history entry. Repeat with two publication tabs: after one saves, the older version must be rejected. Refresh before proceeding.
13. **Blank sanitized preview.** Open VerifyPublish's Publication Manager page. The proposed public fields must start blank; private title/description and evidence must not be copied into its preview. Save a sanitized title such as “Fictional public safety test” and summary “Synthetic review summary about an invented damaged sign. No real allegation.” Use category Hazard and broad fictional location details only. Saving must leave public web/API URLs at 404.
14. **Explicit publication authorization.** Before recording authorization, try an approval/publishing action and expect refusal. Then record a basis such as “Synthetic review fixture: the fictional report author explicitly permits this fictional summary for local testing.” Add a separate administrative reason. Confirm authorization is recorded with a timestamp. Submission/verification alone must never supply this permission; use this wording only for fictional fixtures.
15. **Separate privacy clearance and approval.** Review the exact saved public preview. First record privacy clearance with a reason, then approve publication with another reason. Check the displayed gate states after each action. Neither action should publish; public web/API URLs must remain 404. A summary without clearance or with rejected approval must remain private.
16. **Publish and synchronize.** With every gate satisfied, choose Publish or resynchronize, enter a reason, and tick the explicit confirmation checkbox. Expect the public web/API summary to become available and match the saved safe preview. It must contain no reporter contact details, private description, internal reasons/authorization basis, or evidence attachments. Re-synchronize from a fresh page; expect the same public record and original publication date, with an auditable synchronization action.
17. **Edit or replace authorization.** While published, save a revised sanitized summary. Expect the public record to be hidden, approval/clearance reset, and the updated preview retained privately. Re-clear/reapprove/publish as needed, then record replacement authorization; expect the same hide/reset behavior. No edited content may inherit the previous approval silently.
18. **Revoke, withdraw, or reject publication.** On a freshly republished fictional summary, choose Revoke, supply a reason, and confirm. Public web/API URLs must return 404. Re-clear/reapprove/publish again if testing withdrawal, then withdraw authorization; expect hidden web/API visibility and removed authorization. A publication rejection must also keep the record hidden. These decisions must not change the internally Verified report status shown to the citizen.
19. **Read-only audit logs.** At `/admin/audit`, find the review, evidence access, and publication events. Check action, actor, subject reference/UUID, timestamp, previous/new safe state, and explanation where applicable. Apply action, administrator, reference search, and date filters; dates/times are UTC here. Check pagination/empty states. There must be no ordinary edit/delete audit controls or evidence keys, reporter secrets, or file contents.
20. **Later case lifecycle.** On Lifecycle first complete internal verification. Use the separate Case Progress form to record Action Taken with an explanation, then Closed with another explanation. The initial verification form must remain terminal. Expect status/history/audit updates and the same citizen-facing status. Closed offers no further lifecycle action. These steps must not publish the report or invent a trust-score outcome.
21. **Existing navigation and trust module.** Follow every sidebar item: Dashboard, Report Verification, Evidence Review, Publication Manager, Audit Logs, Trust Score Management, Public Reports, Main Website, and Logout. Open `/admin/trust`; its existing institutional management must remain accessible. Avoid changing real institutions or outcomes merely to demonstrate access. Check back links and active navigation.
22. **English/Bangla and keyboard.** Switch EN/বাংলা on each new admin workspace and report form. Labels, actions, feedback, validation, and empty states should be understandable in both languages; stored status/action values must remain stable. Tab through links/forms, check visible focus and labels, submit using the keyboard, and verify inline errors/success feedback are readable.
23. **Responsive final privacy pass.** Check widths **375, 768, and 1280 px**. Content/cards/forms should wrap; intentional tables may scroll inside their container. Test long fictional titles/notes, confirm no page-wide horizontal overflow or broken links, and revisit the public directory signed out. Only the explicitly published sanitized fixture may be visible. Private drafts, rejected/unapproved/revoked summaries, original evidence, reviewer notes, and reporter identity must remain private.

Record each step as pass/fail with the fictional reference, language, viewport, and observed result. Keep credentials, keys, real personal data, and downloaded evidence out of shared screenshots and the source ZIP. Report failures with the URL and reproduction steps; do not reset the database to repair a failed check.
