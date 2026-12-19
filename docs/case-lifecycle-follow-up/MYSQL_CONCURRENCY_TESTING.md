# Independent MySQL concurrency verification

This is a procedure for an independently approved, disposable MySQL installation.
It has **not been executed** during the case lifecycle review. In-memory SQLite
tests establish application rules, stale-decision handling and rollback behavior;
they do not establish actual MySQL row-lock scheduling.

No executable case-concurrency runner is supplied by this document. An independent
reviewer can implement the worker/barrier protocol below around the existing
Laravel services. The existing
`tests/Integration/EvidenceDeletionRaceMySqlTest.php` illustrates two-process
coordination for a different feature; running it does not verify these case races.

## Approval and isolation

1. Obtain separate approval identifying the test server, a **new empty schema**
   named `tu_test_case_<unique_run_suffix>` and the test-only database accounts.
   This procedure does not authorize migrations against development or production.
2. Have the database operator provision the schema and scoped accounts through
   their secure database administration channel. Do not use the application's
   development credentials or a server administrator account for the test workers.
3. Use a migration account with only the privileges needed by reviewed forward
   migrations on this exact schema. Use a separate worker account with only
   `SELECT`, `INSERT` and `UPDATE` on the same schema. Workers need no global
   privileges, `GRANT OPTION`, DDL or access to other application schemas.
4. Supply credentials privately in each test process's environment or memory.
   Do not put passwords on command lines, in source, `.env`, barrier files or logs.
   Do not copy reports, evidence, users or database dumps from an existing system.
5. Use synthetic citizens, two synthetic administrators, fictional report text
   and fresh UUID retry identifiers. These stage/text tests need no evidence,
   recovery-key provisioning, browser data or live AI service.

Before bootstrapping Laravel, the reviewed runner must set process-only test
configuration: `APP_ENV=testing`, an explicit MySQL host/port/schema/account,
`DB_URL` and `DB_SOCKET` empty, a new test-only `APP_CONFIG_CACHE` path, array
cache/session/mail drivers, and duplicate detection disabled. Redirect Laravel
storage/log/view paths into that run's directory. Do not change existing config
cache files, `.env`, APP_KEY or recovery material. Each worker must receive this
same isolated configuration and repeat all target checks before querying data.

Construct the connection explicitly rather than inheriting any production
connection array. For example, the reviewed runner's guard should follow this
pattern (the `TU_CASE_MYSQL_*` values must all be supplied; no development defaults):

```php
$required = ['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD'];
$parameters = [];
foreach ($required as $field) {
    $value = getenv('TU_CASE_MYSQL_'.$field);
    if (! is_string($value) || $value === '') {
        throw new RuntimeException('Missing isolated MySQL test configuration.');
    }
    $parameters[strtolower($field)] = $value;
}
if (! preg_match('/^tu_test_case_[a-z0-9_]+$/', $parameters['database'])) {
    throw new RuntimeException('Refusing an unapproved schema name.');
}
if (! ctype_digit($parameters['port'])) {
    throw new RuntimeException('An explicit test-server port is required.');
}
config([
    'database.default' => 'case_mysql_race',
    'database.connections.case_mysql_race' => [
        'driver' => 'mysql', 'url' => null, 'unix_socket' => '',
        ...$parameters,
        'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '', 'strict' => true, 'engine' => 'InnoDB',
    ],
    'duplicate_detection.enabled' => false,
    'cache.default' => 'array', 'session.driver' => 'array',
    'mail.default' => 'array',
]);
DB::purge('case_mysql_race');
$connection = DB::connection('case_mysql_race');
if (! app()->environment('testing') || $connection->getDriverName() !== 'mysql') {
    throw new RuntimeException('Refusing a non-test MySQL execution.');
}
$identity = $connection->selectOne(
    'SELECT DATABASE() AS schema_name, CURRENT_USER() AS account_name,
            CONNECTION_ID() AS connection_id, VERSION() AS server_version'
);
if ($identity->schema_name !== $parameters['database']) {
    throw new RuntimeException('Connected schema differs from the approved target.');
}
// Also verify the approved account, server identity and its schema-scoped grants.
// Never print $parameters, passwords, a full DSN or raw exception messages.
```

The guard must run before any fixture or migration. The reviewer must additionally
compare `CURRENT_USER()`, the connected server identity and `SHOW GRANTS` with
the separately approved account/server. A matching schema name alone is not
sufficient isolation. Record the server vendor/version; a MariaDB run must be
reported as MariaDB rather than silently called MySQL.

Immediately before the approved migration, require `SHOW TABLES` to return an
empty result. Abort on a nonempty schema, including a partially migrated earlier
run. After separate approval, run ordinary forward migrations on the explicitly
configured test connection:

```php
// Execute only in the guarded migration process after the approval/empty check.
Artisan::call('migrate', ['--database' => 'case_mysql_race', '--force' => true]);
```

The repository's complete migration chain is needed for its existing dependencies,
including the two additive case migrations:

- `2026_12_15_000100_add_case_stage_to_reports_table.php`
- `2026_12_15_000200_create_report_follow_ups_table.php`

Then use only the worker account. Confirm `reports`, `report_status_histories`,
`admin_audit_events` and `report_follow_ups` use InnoDB, the expected migration
records exist, and `follow_up_owner_retry_unique` is present. Verify the two
workers have different `CONNECTION_ID()` values and independent PDO connections.
Workers repeat the target/identity checks; the empty-schema guard applies only
before the first approved migration, not after the schema has been prepared.
Do not use `RefreshDatabase`, `migrate:fresh`, `db:wipe`, rollback migrations or
table truncation. Create a new synthetic case for each scenario and retain the
schema afterward for independent inspection.

## Worker protocol and fixtures

Use two independent PHP processes, A and B, bootstrapped against the guarded
worker connection. Set a bounded session `innodb_lock_wait_timeout` and UTC
timestamps in each process. Keep test artifacts under a unique
`review/case-lifecycle-follow-up/mysql/<run-id>/` directory. A fresh run must not
reuse old barrier or result files. Do not launch a web server or queue worker.

Each process writes only safe coordination/status metadata: its process and
connection IDs, `locked`, `attempting`, `committed`, `stale`, `replayed` or
`closed_rejected`, and UTC/monotonic start/finish times. A supervisor uses bounded
waits and always rolls back an open transaction in `finally`. Worker failures or
barrier timeouts fail the scenario; they must not be treated as a losing business
decision. Capture safe SQLSTATE/numeric driver codes instead of exception bodies.

Create fixture reports through `ReportService::createAndSubmit()`. Reach Verified
through the existing administrator Submitted → Under Review → Verified workflow.
Use `transitionCase()` for later progress. Capture the actual revision with
`AdminReportLifecycleService::caseRevision()` rather than constructing one.
Snapshot each case's original reference, incident fields, owner, evidence count,
status history, stage audit count/version and publication state before its race.
Use real fixture timestamps; do not backfill events or invent investigation rows.

Coordinate at the database lock boundary. For example, a test-only
`beforeExecuting` callback can announce that worker B is about to execute its
`reports ... FOR UPDATE` query; it must not alter, replace or skip the query.
Worker A acquires that same report row with `lockForUpdate()` inside an outer
transaction before releasing B. Nested service calls in A must use that same
default connection, so their commit does not release A's outer lock prematurely.
Use start/attempt/commit barriers rather than relying only on arbitrary sleeps.

First perform a separate lock probe: A holds the target report lock; a raw query
on B uses a short session `innodb_lock_wait_timeout` and attempts `SELECT ...
FOR UPDATE` on the same primary key. Holding A beyond that timeout must produce
MySQL driver code **1205** on B. Then roll back both probe transactions. This
checks real contention without assuming a missing result file proves a waiter.
Restore a longer bounded timeout for the business races below; unexpected 1205,
deadlock, connection or supervisor errors fail those races. Do not disable locks
or change database isolation to obtain a pass. Record the actual isolation level.

## 1. Competing administrator decisions

1. Prepare a Verified case, administrators A/B and the same initial revision R0.
2. A locks the report in an outer transaction. Start B calling
   `transitionCase(report, adminB, CaseStage::ActionTaken, explanationB,
   privateNotesB, R0)`; wait until B announces its lock attempt.
3. While holding the lock, A calls `transitionCase()` to Under Investigation with
   R0. Assert B has not completed. Commit A's outer transaction.
4. B must then reject R0 with `ValidationException` on `revision`; at the HTTP
   boundary this corresponds to 422. It must not append its own history/audit.
5. Assert stage Under Investigation, report workflow still Verified, version
   exactly one higher, and exactly one new `case.stage_changed` audit belonging
   to A with A's public explanation/private notes. Investigation creates no
   synthetic report-workflow history. Reference/incident/evidence/publication
   state must remain as expected.
6. Repeat with a fresh case and the lock order reversed. Also race two identical
   stage requests: one decision succeeds and one is stale, with one audit total.

Retain the existing Verified → Action Taken shortcut. A stale B must be rejected
even though Action Taken would remain a permitted *next* stage after A's decision.
This specifically tests revision enforcement rather than only graph rejection.

## 2. Concurrent follow-up retries

1. Prepare a nonterminal submitted case and its owner, one UUID retry key and one
   supporting-text value. Snapshot the complete parent row from the database.
2. A locks the parent report in an outer transaction. B calls
   `ReportFollowUpService::submit()` with that same report/owner/key/text and
   announces its attempt at the parent lock.
3. A calls the same service/key/text while holding the lock, receives
   `created=true`, and commits the outer transaction. B then finishes with
   `created=false` and the same follow-up UUID/content/timestamp.
4. Assert exactly one child for `(report_id,user_id,idempotency_key)`, the unique
   database constraint still present, and complete parent-row bytes unchanged.
   Stage version, workflow history, audit count, publication records and evidence
   must be unchanged. Follow-ups must not create a second report or AI case.
5. Repeat with a fresh case and reversed lock order. Repeat with different text
   competing for the same key: one child wins and the other call returns a
   `ReportStateException` with status 409, without overwriting the winning text.

## 3. Closure racing a new follow-up

Run both orderings with different fresh Action Taken cases and new retry keys:

| Lock winner | Second worker | Required final result |
|---|---|---|
| Closure | New owner follow-up | Closure commits; waiting follow-up re-reads Closed and rejects with 409; no new child. |
| Owner follow-up | Closure | Follow-up commits once; closure then commits; the child is retained and linked to that same original case. |

Use `AdminReportLifecycleService::transitionCase(..., CaseStage::Closed, ...,
currentRevision)` for the closure and the ordinary follow-up service for the
citizen write. Hold/release the same parent row as in the earlier scenarios.
Afterward, new keys must reject on Closed. An identical retry of a follow-up
that committed before closure must return its existing receipt without touching
the closed report or adding history. Rejected-case terminal rules are covered by
the application tests; do not force an invalid Action Taken → Rejected transition
to fabricate another race.

## Results and independent acceptance

For every scenario retain: source commit/diff identity, command/runner version,
MySQL vendor/version and isolation level, safe server/schema/account identifiers,
distinct connection IDs, barrier/timing sequence, safe exit/error categories,
before/after synthetic counts and hashes, and each assertion's pass/fail result.
Do not retain connection secrets, raw request bodies, private notes or credential
fixtures in review exports. Preserve initial failures and subsequent corrections.

Report each result separately as PASS, FAIL or NOT RUN. A successful lock probe
alone is insufficient: both administrator orderings, idempotency outcomes and
both closure/follow-up orderings must also match the specified business results.
Review owner/admin tracking projections after each race to confirm deterministic
timestamp ordering, unchanged original reference and citizen exclusion of private
notes/administrator details. Leave the disposable data for the approved reviewer;
any later schema/account removal is a separately controlled operator action.

Until this procedure is independently executed, the case review must state:
**actual two-connection MySQL concurrency verification NOT RUN**. Do not combine
SQLite, browser, older Evidence Vault race or source-inspection results into a
claim that these MySQL case races passed.
