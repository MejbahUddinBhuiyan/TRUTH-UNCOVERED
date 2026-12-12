# Changelog — Fraud & Spam Moderation (`sarika_22201794_02`)

## Added
- `config/moderation.php`
- Enums: `FlagReason`, `FlagReviewStatus`, `ModerationStatus`, `ModerationPriority`, `ModerationAction`, `ModerationVisibility`, `UserModerationActionType`
- Migrations: `add_moderation_visibility_to_reports_table`, `create_moderation_cases_table`, `create_report_flags_table`, `create_moderation_decisions_table`, `create_user_moderation_actions_table`, `create_notifications_table`
- Models & Factories: `ReportFlag`, `ModerationCase`, `ModerationDecision`, `UserModerationAction`, `ReportFlagFactory`, `ModerationCaseFactory`
- Notifications: `FlagSubmittedNotification`, `ModerationOutcomeNotification`, `UserModerationActionNotification`
- Services & Policy Layer: `ReportFlagService`, `ModerationQueueService`, `ReportVisibilityService`, `ModerationDecisionService`, `RepeatOffenderService`, `ModerationException`, `ModerationCasePolicy`, `ReportFlagPolicy`, `ModerationServiceProvider`
- Requests & Controllers: `StoreReportFlagRequest`, `ModerateReportRequest`, `OffenderActionRequest`, `RevokeModerationActionRequest`, `ModerationQueueFilterRequest`, `Web\ReportFlagController`, `Api\V1\ReportFlagController`, `Admin\ModerationDashboardController`, `Admin\FlaggedReportController`, `Admin\OffenderManagementController`, `Api\V1\Admin\ModerationAdminController`
- Routes: `routes/moderation_web.php`, `routes/moderation_api.php`
- Views & Localization: `lang/en/moderation.php`, `lang/bn/moderation.php`, `resources/views/reports/partials/flag-report.blade.php`, `resources/views/reports/partials/moderation-notices.blade.php`, `resources/views/admin/moderation/*`
- Seeder: `database/seeders/ModerationDemoSeeder.php`
- Automated Tests: `tests/Unit/Moderation/ModerationServicesTest.php`, `tests/Feature/Moderation/CitizenFlaggingTest.php`, `tests/Feature/Moderation/ModerationQueueAndAbuseTest.php`, `tests/Feature/Moderation/AdminModerationAndVisibilityTest.php`, `tests/Feature/Moderation/RepeatOffenderAndRestrictionsTest.php`
- Documentation, Postman Collection & Review Packager: `docs/fraud-spam-moderation/*`, `scripts/fraud-moderation-review-zip.ps1`

## Updated
- `bootstrap/providers.php` (registered `ModerationServiceProvider`)
- `app/Models/Report.php`, `app/Models/PublicCaseSummary.php`, `app/Models/User.php`
- `app/Services/AdminAuditLogQuery.php` (added 11 `moderation.*` audit actions)
- `app/Services/Reports/ReportService.php` & `app/Http/Controllers/Web/OfflineWorkspaceController.php` (enforced active reporting restrictions across web, API, and Offline PWA submission)
- `routes/web.php`, `routes/api.php`
- `resources/views/layouts/admin.blade.php`, `resources/views/public-reports/show.blade.php`, `resources/views/dashboard.blade.php`, `resources/views/reports/create.blade.php`
- `lang/en/admin.php`, `lang/bn/admin.php`
