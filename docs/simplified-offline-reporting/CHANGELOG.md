# Change log

Baseline: `module-2`, commit `10e849b085fe968485d99b3f2922838862f56001`.
Work remains uncommitted on `feature/simplified-offline-reporting`.

## 15 December 2026 — final UI cleanup and Windows dependencies

- Remove the legacy vault recovery link and discovery from normal reporting;
  retain encrypted historical records and the separate recovery page.
- Separate historical lost-key, recovery-request and authentication notices;
  preserve healthy synchronization and the actual Evidence Vault.
- Present pending counts as localized English/Bangla sentences.
- Pin Windows `regex` to the verified `2026.11.9` binary and document a targeted
  installation that preserves other installed packages.
- See [FINAL_UI_CLEANUP.md](FINAL_UI_CLEANUP.md) for scope and validation.

## 14 December 2026 — final targeted correction

- Prepare authenticated, durable account-bound write-only enrollment for new
  offline reports after logout, with no prior report or extra passphrase.
- Add v3 proof validation while preserving v2/legacy recovery, revoked/deleted
  account protections and untouched historical unbound ciphertext.
- Correct reconnection authentication, retained input, scoped stale-error cleanup,
  pending counts/states and online recovery links in English and Bangla.
- Verify genuine isolated browser shutdown/reopen; retain all attempts and results
  in the review workflow. See [FINAL_TARGETED_CORRECTION.md](FINAL_TARGETED_CORRECTION.md).

## Simplified feature retained

- Bilingual ordinary report fields, encrypted additive local storage, Save Draft
  versus confirmed Submit intent, normal authentication and automatic foreground
  synchronization into My Reports.
- Existing report lifecycle, Evidence Vault services and duplicate-detection
  observer integration; no automatic publication or approval.
- Separate legacy recovery shell and original passphrase format, with original
  encrypted drafts/attachments retained.

## Corrections

- H01: early fail-closed submit guard, disabled startup credentials, online-only
  password collection, bounded storage operations and isolated legacy discovery.
- H02: legacy account selection uses the actual server-authenticated numeric owner;
  database enumeration is optional.
- H03: additive durable account identities and recovery-key registry, version 2
  account-bound envelopes, revocation and explicit fail-closed compatibility policy.
- M01/M02: coordinated per-report mutations/editing/sync, acknowledgement rebasing,
  owned conflict recovery, authoritative evidence acceptance and rejected-file
  repair before manifest freeze, with fresh submission confirmation.
- M03/M04: input/evidence retention across delayed authentication failure and
  immediate credential/UI/request revocation on account change.
- M05: explicit atomic clean-install provisioning, pinned recovery identity,
  public-key freshness and restoration-only handling of lost established keys.
- M06/M07: safe exception diagnostics/generic errors and transactional report-first
  evidence deletion authorization plus required-evidence submission locks.
- M08: persistent waiting-update state, controller-change sync pause and coordinated
  cross-tab save-and-reload behavior.
- L01/L02/L03: corrupted-record isolation without deletion, established application
  startup commands, and bilingual labels/errors/focus/accessibility corrections.
- The ordinary online-form bridge retains input through the POST acknowledgement;
  a lost response can reconcile the exact same-UUID owned submission.

## Setup, preservation and evidence

The additive migration
`2026_12_13_000100_add_durable_offline_account_identity.php` is now required. It was
not run against the existing development database. Preserve established private
recovery material and APP_KEY; back them up together with database account
identities/recovery registry. See [RECOVERY_POLICY.md](RECOVERY_POLICY.md).

No commit, push, merge, environment overwrite, destructive development migration,
real-account deletion, browser database clearing or established-key rotation is
part of these corrections. No new ZIP is generated. Full source, complete tracked
and untracked patches, finding statuses and retained test evidence are supplied
in the four correction reports listed in [TEST_REPORT.md](TEST_REPORT.md).
