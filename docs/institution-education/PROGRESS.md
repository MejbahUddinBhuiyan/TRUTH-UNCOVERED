# Progress: Institution Trust Ranking and Legal Awareness

## Baseline (before any changes)
- Branch: feature/institution-trust-legal-awareness
- Commit: 2c34c37 merge: integrate multi-admin verification, organization assignment, Brevo notifications and impact stories
- php artisan test: 807 passed (7270 assertions), 61.46s

## Phase 1: Audit (done)
- Existing Community Trust Score is outcome and response-time based. It is not changed.
- Incident-count x severity ranking is a separate metric (Feature 1). Naming pending Mejbah.
- Severity, institution confirmation and all of Feature 2 do not exist yet.

## Phase 2: Ranking backend
- [x] Step 1: config/incident_ranking.php, ReportSeverity, IncidentScoreStatus, IncidentScoreCalculator, unit tests
- [ ] Next: severity and institution assessment table, eligibility query, recalculator, observer

## Rules
- Never commit .env. Additive migrations only. No migrate:fresh.
