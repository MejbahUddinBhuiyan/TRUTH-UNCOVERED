# Changelog

## 2026-12-12 — Anonymous Reporting and Verified Citizen Badge

- Database: `users.citizen_verified_at`; tables `citizen_verification_requests`, `citizen_verification_documents`, `citizen_verification_events`.
- Anonymous reporting: kept existing anonymous default; added public identity preview; Verified Citizen attribution requires a current badge (server-side); public report page shows a server-decided Reporter label.
- Citizen verification: request page with local preview and consent, status page with all states, cancel, resubmit, API.
- Secure NID storage: type/dimension validation, decompression-bomb guard, re-encoding, per-file encryption with a separate key, fail-closed reads.
- Admin Panel: Citizen Verification section (stats, filters, pagination), protected viewer, checklist, approve/reject/revoke with row locks and version checks, shared audit log integration.
- Badge component, email notifications, retention cleanup command + schedule, fictional seeder and test card.
- English and Bangla translations; 60 new automated tests.
