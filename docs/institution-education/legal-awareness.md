# Legal Awareness articles and topic updates

## Implementation

Legal-awareness content uses the shared `users` table, article categories, topics, articles and topic-subscription tables. Contributors and admins use the existing article workspace; public pages only query currently published articles. Article bodies render as escaped text and source links are limited to safe HTTP(S) URLs.

Signed-in readers can follow topics. First publication schedules a queued job after the article transaction commits. The job rechecks publication and topic membership, then writes a database notification and its `article_notification_deliveries` deduplication row atomically. One delivery is recorded per article and user, even when several followed topics match. Notifications contain only an article ID; opening a withdrawn article displays an unavailable notice instead of article content. Email is not used.

## Database

Phase F uses the existing `topic_subscriptions`, `article_notification_deliveries`, and Laravel `notifications` tables. No new notifications table or migration is required. The Phase A legal-awareness migration must already be applied to the target database; use the normal additive migration command when provisioning a new environment:

```powershell
php artisan migrate
```

The optional `LegalAwarenessDemoSeeder` is not called by `DatabaseSeeder`. It creates 12 clearly fictional draft articles and requires an existing admin or approved contributor. Run only in a non-production environment:

```powershell
php artisan db:seed --class=LegalAwarenessDemoSeeder
```

## Manual checks

1. Open **Know Your Rights → Browse topics** as a guest; confirm follow actions lead to login.
2. Log in, follow a topic twice, and confirm only one followed-topic entry; unfollow twice and confirm it is removed.
3. Publish a new article attached to a followed topic. Confirm one database notification appears and opens the public article.
4. Follow multiple topics attached to that article and confirm the same user still receives one notification.
5. Mark the notification as read. Sign in as another user and confirm the first user's notification URL cannot be opened or changed.
6. Unpublish the article before the queue job runs, or unfollow before it runs; confirm no notification is delivered. Withdraw an article after delivery and confirm opening its notification shows only the unavailable notice.
7. Check both locales and confirm drafts, unpublished articles and archived articles remain absent from public pages.

Run a worker for the configured queue connection with:

```powershell
php artisan queue:work --tries=5
```
