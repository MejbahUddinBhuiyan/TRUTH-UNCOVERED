# Backend correction checks

Sensitive report, evidence and authentication failures record only the exception
class, a fixed safe error code and a generated correlation UUID. Database query
exceptions use this policy in every context because their messages can contain
private SQL bindings. Background report/evidence service failures use the same
policy. Exception messages, traces, SQL, request bodies and credentials are not
passed to the logger. Ordinary application logging and evidence custody logging
remain enabled. Sensitive HTTP 500 responses stay generic even in debug mode;
the correlation UUID is available in `X-Correlation-ID` for diagnosis.

Evidence deletion now locks and reloads the report before locking the evidence,
then repeats policy authorization inside the transaction. Offline submission
locks its draft, report and required evidence in that order. A deletion that
starts after submission must fail; a deletion that wins first prevents final
offline submission because the required evidence is missing. SQLite regressions
verify those state transitions; they do not establish MySQL locking behavior.

The two-process MySQL regression is prepared in
`tests/Integration/EvidenceDeletionRaceMySqlTest.php` with a separate worker.
The user-supplied pre-correction baseline records a real MariaDB pass with 12
assertions; this final enrollment session did not rerun it. For a future rerun,
provision a **new, empty,
disposable** schema named `tu_test_*` using an isolated testing MySQL account.
Configure the ordinary MySQL test connection in the testing process, set
`TU_MYSQL_RACE_DATABASE` to that disposable schema, then run:

```powershell
php vendor/phpunit/phpunit/phpunit tests/Integration/EvidenceDeletionRaceMySqlTest.php --log-junit review/mysql-race-independent.junit.xml
```

The guard skips when that variable is absent, rejects other schema names and
refuses to migrate a nonempty schema. It removes `DB_URL` from its connection so
the explicitly named schema cannot be overridden. It runs additive migrations
only in that empty schema, uses synthetic accounts/reports and disposable vault
keys, and leaves the schema for inspection. Never point it at development or
production data. The test coordinates a stale authorization in a child process,
holds the report lock while submission completes in the parent, verifies the
delete waited, and expects its locked state recheck to deny deletion.

`POST /reports/offline-api/drafts/{uuid}/state` returns owned authoritative
metadata without placing account-routing fields in URL history. Evidence
acceptance and manifest mutability are explicit and separate from metadata
acknowledgement. Rejected first uploads remain repairable before evidence
acceptance. Any accepted evidence freezes the existing manifest under the
original backend integrity rules.

A lost response after an ordinary online report POST can be reconciled by the
same client UUID: only the exact canonical payload of an owned, already submitted
report with a real reference and no pending attachment manifest is acknowledged.
No report content is overwritten. Divergent payloads and ambiguous attachment
states remain preserved as conflicts for recovery.
