# Changelog — Offline PWA feature

- PWA foundation: manifest, icons, static offline shells and reviewed public caching.
- Encrypted local reports and attachments: IndexedDB, vault lock/unlock, revision management and legacy compatibility.
- Offline dashboard: bilingual search, filters, sorting, previews and deletion controls.
- Guest vaults: local reporting without prior login after initial app caching; consent-based copy to destination account vault.
- Server transfer: additive tracking migration, session-authenticated endpoints, encrypted evidence upload, version conflict handling, retry safety and explicit submission receipts.
- Integration: existing report/evidence/admin/publication workflows retained.
- UI polish: shared toast feedback, styled auth links, checkbox selection, filter action, clearer connection and privacy messages, selected timestamp formatting and v7 cache.
- Testing: 414 Laravel tests and 18 Playwright executions passed in the recorded final run. See TEST_REPORT for limitations and pending confirmations.

Generated build assets and review archives are excluded from Git. Integrate through a reviewed feature-branch pull request, not an unreviewed merge into main.
