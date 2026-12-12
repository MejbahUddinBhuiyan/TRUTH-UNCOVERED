# Manual verification guide

Use fictional reports and non-sensitive image fixtures only. Keep existing browser data and vaults intact; use a separate browser profile for new guest tests.

1. Start Laravel on port 1366. Build assets with `npm.cmd run build`. Open the site online and verify the service worker and `truth-uncovered-shell-v7` cache. Save and lock before updating workers; do not clear IndexedDB.
2. DevTools Network > Offline. Reload. Open the offline workspace and create a guest vault using a separate disposable passphrase (never share real passphrases). Create a fictional incident with a valid past/current date, select anonymous preference, attach a test PNG, save. Confirm the toast and one local record.
3. Search for the title and a nonmatching string; reset filters. Preview evidence. Reload offline, unlock and recover the draft. Edit and save; confirm the same record and attachment remain.
4. Restore connectivity. Sign in as a fictional citizen in the same profile. Unlock guest vault, select only the desired draft, enter the existing destination vault passphrase (or create one if absent), authorize association. Confirm guest original remains.
5. Open copied account draft, authorize synchronization, click Sync now. Confirm synchronized with evidence. Verify server draft status and null submission timestamp in MySQL using read-only queries.
6. Explicitly confirm submission for a disposable test report. Verify the receipt, same linked report ID, submitted timestamp, admin review and protected evidence preview. Do not publish unless intentionally testing the separate publication workflow.
7. For automatic sync confirmation, use a separate unsubmitted draft: authorize it, enable automatic private-draft sync, go offline without locking or reloading, edit/save, reconnect without clicking Sync now. Confirm the newest revision reaches the server and submitted_at stays null. Record checkbox and toast behavior.
8. Verify success and error toasts at different scroll positions, English/Bangla UI, filters and responsive layout. Lock, log out and sign in as a different test account in the same profile; previous account vault must not appear. Guest vault is independently passphrase-protected. Do not delete or reset any vault.

Run regression commands from the repository root:

```powershell
php artisan test --do-not-cache-result
.\vendor\bin\pint.bat --test
npm.cmd run build
npx.cmd --no-install playwright test
git diff --check
```

Verify isolated database configuration before testing. Browser test ports: 1377 and 5175. Keep private evidence, account secrets and screenshots containing personal data out of shared archives.
