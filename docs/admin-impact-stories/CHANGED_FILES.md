# Changed-file inventory — Feature 1 (`feature/multi-admin-verification-brevo`)

Compared with `cc89793` (`feature/analytics-bribe-gemini`). 59 new files, 16 modified files.

## Modified existing files (shared — integrate carefully)

| File | Exact change |
|---|---|
| `.env.example` | Added blank `BREVO_*` placeholders after the MAIL_* block. |
| `app/Http/Controllers/Admin/ReportReviewController.php` | `index`: extra validated filters + `adminQueueFilter()`, eager-loads active assignment, passes `organizations`/`districts`. `updateStatus`: optional `rejection_category`/`internal_note`, wraps the existing transition + a `ReportReviewDecision` row in one transaction. |
| `app/Http/Controllers/Web/LanguageController.php` | Also stores the chosen locale in `users.preferred_locale` for signed-in users (email language). |
| `app/Models/Report.php` | New relations `evidenceRequests`, `organizationAssignments`, `activeAssignment`, `reviewDecisions`; new scope `scopeAdminQueueFilter` (existing `scopeFilter` unchanged). |
| `app/Services/AdminAuditLogQuery.php` | New action names in `ACTIONS`; `state()` allows `request_status`, `assignment_status`, `is_active`. |
| `bootstrap/providers.php` | Registers `MultiAdminVerificationServiceProvider`. |
| `config/services.php` | New `brevo` block (env-driven). |
| `lang/bn/admin.php` | Same as English, in Bangla. |
| `lang/en/admin.php` | Audit action/subject/state labels for the new actions; `validation.stale_review` text changed to the required multi-admin message. |
| `phpunit.xml` | Forces `BREVO_ENABLED=false` and an empty `BREVO_API_KEY` in tests. |
| `resources/views/admin/dashboard.blade.php` | One `@include('admin.partials._dashboard_workflow')` before the workloads section. |
| `resources/views/admin/reports/index.blade.php` | `@include` of extra filters inside the filter grid, selected-filter chips, and badges under each title. |
| `resources/views/admin/reports/show.blade.php` | `@include` of section nav, workflow panels (before "Administrator Verification Form"), and decision fields inside the verification form. |
| `resources/views/layouts/admin.blade.php` | Two sidebar entries: Organizations, Email Notifications. |
| `resources/views/reports/case.blade.php` | One `@include('reports.partials._case_workflow')` before the progress section. |
| `routes/web.php` | `require __DIR__.'/multi_admin_web.php';` at the end. |

## New database migrations

- `database/migrations/2026_12_18_100100_create_organizations_table.php`
- `database/migrations/2026_12_18_100200_create_report_evidence_requests_table.php`
- `database/migrations/2026_12_18_100300_create_report_organization_assignments_table.php`
- `database/migrations/2026_12_18_100400_create_report_review_decisions_table.php`
- `database/migrations/2026_12_18_100500_create_email_notifications_table.php`
- `database/migrations/2026_12_18_100600_add_preferred_locale_to_users_table.php`

## New environment variable names

`BREVO_API_KEY`, `BREVO_SENDER_EMAIL`, `BREVO_SENDER_NAME`, `BREVO_ENABLED` (optional: `BREVO_API_URL`, `BREVO_TIMEOUT`, `BREVO_CONNECT_TIMEOUT`, `BREVO_QUEUE`).

## Queue and scheduler

- Emails are queued jobs (`App\Jobs\SendEmailNotification`). With `QUEUE_CONNECTION=database` run `php artisan queue:work --tries=5`.
- No scheduler entries are required.

## New files

- `app/Http/Controllers/Admin/EmailNotificationController.php`
- `app/Http/Controllers/Admin/OrganizationController.php`
- `app/Http/Controllers/Admin/ReportWorkflowController.php`
- `app/Http/Controllers/Web/EvidenceRequestResponseController.php`
- `app/Jobs/SendEmailNotification.php`
- `app/Models/EmailNotification.php`
- `app/Models/Organization.php`
- `app/Models/ReportAssignmentEvent.php`
- `app/Models/ReportEvidenceRequest.php`
- `app/Models/ReportOrganizationAssignment.php`
- `app/Models/ReportReviewDecision.php`
- `app/Observers/ReportStatusHistoryWorkflowObserver.php`
- `app/Providers/MultiAdminVerificationServiceProvider.php`
- `app/Services/MultiAdmin/EvidenceRequestService.php`
- `app/Services/MultiAdmin/MultiAdminGuard.php`
- `app/Services/MultiAdmin/OrganizationAssignmentService.php`
- `app/Services/MultiAdmin/OrganizationService.php`
- `app/Services/Notifications/BrevoEmailService.php`
- `app/Services/Notifications/BrevoSendResult.php`
- `app/Services/Notifications/EmailContentRenderer.php`
- `app/Services/Notifications/ReportNotificationService.php`
- `app/View/Composers/AdminDashboardWorkflowComposer.php`
- `app/View/Composers/AdminReportWorkflowComposer.php`
- `app/View/Composers/CitizenCaseWorkflowComposer.php`
- `database/factories/OrganizationFactory.php`
- `database/seeders/MultiAdminDemoSeeder.php`
- `lang/bn/multi_admin.php`
- `lang/en/multi_admin.php`
- `resources/views/admin/email-notifications/index.blade.php`
- `resources/views/admin/organizations/form.blade.php`
- `resources/views/admin/organizations/index.blade.php`
- `resources/views/admin/partials/_dashboard_workflow.blade.php`
- `resources/views/admin/reports/partials/_active_filters.blade.php`
- `resources/views/admin/reports/partials/_decision_fields.blade.php`
- `resources/views/admin/reports/partials/_multi_admin_workflow.blade.php`
- `resources/views/admin/reports/partials/_organization_select.blade.php`
- `resources/views/admin/reports/partials/_queue_badges.blade.php`
- `resources/views/admin/reports/partials/_queue_filters.blade.php`
- `resources/views/admin/reports/partials/_workflow_flash.blade.php`
- `resources/views/admin/reports/partials/_workflow_nav.blade.php`
- `resources/views/emails/notifications/html.blade.php`
- `resources/views/emails/notifications/text.blade.php`
- `resources/views/reports/partials/_case_workflow.blade.php`
- `routes/multi_admin_web.php`
- `tests/Feature/MultiAdmin/AdminQueueAndDecisionTest.php`
- `tests/Feature/MultiAdmin/BrevoEmailNotificationTest.php`
- `tests/Feature/MultiAdmin/Concerns.php`
- `tests/Feature/MultiAdmin/EndToEndWorkflowsTest.php`
- `tests/Feature/MultiAdmin/EvidenceRequestWorkflowTest.php`
- `tests/Feature/MultiAdmin/LocalizedPagesTest.php`
- `tests/Feature/MultiAdmin/MultiAdminDemoSeederTest.php`
- `tests/Feature/MultiAdmin/OrganizationAssignmentTest.php`
- `tests/Feature/MultiAdmin/OrganizationManagementTest.php`

# Changed-file inventory — Feature 2 (`feature/impact-stories-outcomes`)

Compared with Feature 1 branch. 32 new files, 12 modified files.

## Modified files (shared)

| File | Exact change |
|---|---|
| `app/Models/Report.php` | New relations `caseOutcome`, `impactStories`. |
| `app/Services/AdminAuditLogQuery.php` | Impact-story/outcome actions in `ACTIONS`; `state()` allows `story_status`, `verification_status`. |
| `bootstrap/providers.php` | Registers `ImpactStoriesServiceProvider`. |
| `lang/bn/admin.php` | Same in Bangla. |
| `lang/bn/multi_admin.php` | Same in Bangla. |
| `lang/en/admin.php` | Audit labels for `outcome.*` and `impact_story.*`. |
| `lang/en/multi_admin.php` | Section-nav label `sections.outcome`. |
| `resources/views/admin/reports/partials/_workflow_nav.blade.php` | Adds the "Documented outcome" anchor. |
| `resources/views/admin/reports/show.blade.php` | One `@include('admin.reports.partials._documented_outcome')`. |
| `resources/views/layouts/admin.blade.php` | Sidebar entry "Impact Stories". |
| `resources/views/layouts/site.blade.php` | `meta description` now `@yield('meta_description', <same default>)`; `@stack('meta')` in `<head>`; `@stack('scripts')` before `</body>`; "Impact Stories" link in desktop and mobile nav, placed after the Analytics link and before the trust link (the mobile nav was merged by hand with the Analytics link from `feature/analytics-bribe-gemini`). |
| `routes/web.php` | `require __DIR__.'/impact_stories_web.php';` at the end. |

## New migrations

- `database/migrations/2026_12_18_200100_create_case_outcomes_table.php`
- `database/migrations/2026_12_18_200200_create_impact_stories_table.php`

## New environment variables / queue / scheduler

None for Feature 2.

## New files

- `app/Http/Controllers/Admin/CaseOutcomeController.php`
- `app/Http/Controllers/Admin/ImpactStoryController.php`
- `app/Http/Controllers/Web/ImpactStoryController.php`
- `app/Models/CaseOutcome.php`
- `app/Models/ImpactStory.php`
- `app/Models/ImpactStoryReview.php`
- `app/Providers/ImpactStoriesServiceProvider.php`
- `app/Services/ImpactStories/CaseOutcomeService.php`
- `app/Services/ImpactStories/ImpactStoryService.php`
- `app/Services/ImpactStories/PublicTextPrivacyScanner.php`
- `app/View/Composers/AdminReportOutcomeComposer.php`
- `database/seeders/ImpactStoryDemoSeeder.php`
- `lang/bn/impact.php`
- `lang/en/impact.php`
- `resources/views/admin/impact-stories/_badge.blade.php`
- `resources/views/admin/impact-stories/form.blade.php`
- `resources/views/admin/impact-stories/index.blade.php`
- `resources/views/admin/impact-stories/show.blade.php`
- `resources/views/admin/reports/partials/_documented_outcome.blade.php`
- `resources/views/impact-stories/_card.blade.php`
- `resources/views/impact-stories/_share.blade.php`
- `resources/views/impact-stories/_story_body.blade.php`
- `resources/views/impact-stories/index.blade.php`
- `resources/views/impact-stories/show.blade.php`
- `routes/impact_stories_web.php`
- `tests/Feature/ImpactStories/Concerns.php`
- `tests/Feature/ImpactStories/EndToEndStoryWorkflowTest.php`
- `tests/Feature/ImpactStories/ImpactStoryDemoSeederTest.php`
- `tests/Feature/ImpactStories/ImpactStoryWorkflowTest.php`
- `tests/Feature/ImpactStories/PublicImpactStoriesTest.php`
