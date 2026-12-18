# Moderation Policy & Safeguards

1. **A Flag Is Not Proof:** Citizen flags represent moderation concerns requiring human inspection. The platform never automatically marks a report as false or rejected when citizens flag it.
2. **No Automatic Content Hiding:** Reaching `queue_threshold` (`3` distinct citizens) or receiving `urgent` privacy/safety flags places the report in the administrator queue (`ModerationCase`). Visibility changes only after an explicit, authenticated administrator decision (`hide_report` / `restore_report`).
3. **Human Review Required for All Sanctions:** Burst flagging or prior dismissed flags are surfaced as informational review signals with an explicit non-punitive disclaimer. Users are never automatically punished based on IP address, flagging frequency, or controversial topics.
4. **Least-Restrictive Proportionate Sanctions:**
   - First-tier policy violations normally receive a historical `warning`.
   - Scoped `temporary_reporting_restriction` and `temporary_flagging_restriction` pause only the specific capability involved rather than locking the user out of drafts, case tracking, or moderation notifications.
   - All restrictions carry explicit start and expiration timestamps and may be revoked early with a documented reason.
5. **Mandatory Reason & Immutable Audit Trail:** Every moderation case transition, visibility change, warning, restriction, and early revocation requires an explanation of 10–2,000 characters and records an immutable `admin_audit_events` row.
6. **Separation From Verification & Evidence Vault:** Hiding a report from public directories never alters internal report verification statuses, evidence vault files, status histories, or trust score histories.
