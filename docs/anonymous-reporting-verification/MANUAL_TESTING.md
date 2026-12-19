# Manual testing (beginner friendly)

Start: `php artisan serve --port=1350` and open http://127.0.0.1:1350. All accounts below use password `password`. Use only `fixtures/fictional-nid-test-card.png`.

| # | Scenario | Steps | Expected | Screenshot |
|---|---|---|---|---|
| 1 | Anonymous report | Log in `citizen-a@example.test` → My Reports → Create New Report → step 3 | "Anonymous submission" selected; preview says **Reporter: Anonymous Citizen**; Verified option disabled with "Requires a current Verified Citizen badge" | Step 3 with preview |
| 2 | Request verification | Dashboard → View verification status → Request verification → choose fictional card → tick consent → Submit | Green message, status **Pending review**, reference `TU-VER-…` | Status page |
| 3 | Duplicate | Open `/citizen/verification/create` again | Redirected with "You already have an active request…" | |
| 4 | Encrypted file | VS Code: `storage/app/private/identity-verification/` | Only random `.tuid` names, unreadable | Folder view |
| 5 | Admin review | Log out, log in `verification-admin@example.test` → Citizen Verification | Stats + queue, no images in queue | Queue |
| 6 | Viewer | Review request → Start review → View protected image → zoom/rotate | Image shows; "CONFIDENTIAL · viewed by …" strip | Viewer |
| 7 | Approve | Tick all 5 checks + confirmation → Approve | Status **Verified Citizen**; Audit Logs shows "Citizen verification approved" | Audit log |
| 8 | Badge | Log in as citizen A → Dashboard → switch to বাংলা | Badge **Verified Citizen** / **যাচাইকৃত নাগরিক** | Both languages |
| 9 | Verified + anonymous | As citizen A, submit a report with Anonymous | Submitted normally (status Submitted, not auto-verified) | |
| 10 | Reject + resubmit | Citizen B: start review → Reject "unreadable image" with a message → log in B | Reason + message visible, internal note not; "Submit a new request" button | |
| 11 | Unauthorized | As citizen B open citizen A's admin review URL | 403; `/citizen/verification/{A's uuid}/cancel` → 404 | |
| 12 | Revoke | Admin → approved request → reason + confirm → Revoke badge | Badge gone for A; A's reports still listed | |
| 13 | Retention | `php artisan verification:purge-documents --dry-run` | "Eligible: 0 …" (nothing expired yet) | Terminal |
| 14 | Mobile | DevTools device toolbar 320 / 375 / 768 px on all pages | No horizontal scroll, Bangla readable | |
