"""Export four sanitized correction reports. Never creates an archive or mutates Git.

Run after verification: python scripts/export-simplified-corrections.py --generate
Optional review/correction-artifacts/final-summary.json supplies final headline
counts, finding statuses, build status, limitations and any additional commands.
Use --summary review/correction-artifacts/<run>/summary.json to retain separate
headline summaries for later correction sessions.
Without that file, runner evidence is reported but headline totals stay pending.
"""

from __future__ import annotations

import argparse
from datetime import datetime
import difflib
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys
import xml.etree.ElementTree as ET
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

ROOT = Path(__file__).resolve().parents[1]
REVIEW = ROOT / "review"
ARTIFACTS = REVIEW / "correction-artifacts"
BRANCH = "feature/simplified-offline-reporting"
BASELINE = "module-2"
MARIADB_BASELINE = (
    "User-supplied baseline: the real MariaDB two-connection concurrency test passed with 12 assertions before this final correction. "
    "This final enrollment session did not rerun that opt-in disposable-schema test; retained SQLite/browser reruns do not independently establish database lock scheduling."
)
OUTPUT_NAMES = (
    "SIMPLIFIED_OFFLINE_CORRECTION_REPORT.md",
    "SIMPLIFIED_OFFLINE_UPDATED_SOURCE.md",
    "SIMPLIFIED_OFFLINE_UPDATED_DIFF.txt",
    "SIMPLIFIED_OFFLINE_TEST_RESULTS.txt",
)
ROOT_FILES = {"package.json", "package-lock.json", "composer.json", "composer.lock",
              "phpunit.xml", "playwright.config.js", "playwright.corrections.config.js",
              "vite.config.js", "README.md", ".gitignore", "artisan"}
AI_FILES = {"ai-service/requirements.txt", "ai-service/README.md"}
SOURCE_ROOTS = {"app", "bootstrap", "config", "database", "docs", "lang", "public",
                "resources", "routes", "scripts", "tests"}
EXTENSIONS = {".php", ".js", ".mjs", ".css", ".html", ".json", ".md", ".py",
              ".xml", ".ini", ".toml", ".txt", ".yml", ".yaml", ".cnf", ".webmanifest", ".ps1"}
FORBIDDEN_PARTS = {".git", ".aws", ".codex", ".agents", "vendor", "node_modules",
                   "storage", "review", "reviews", ".venv", "venv", "__pycache__",
                   "uploads", "sessions", "logs", "test-results", "playwright-report"}
SECRET_PATTERNS = (
    re.compile(r"-----BEGIN (?:RSA |EC |OPENSSH |ENCRYPTED )?PRIVATE KEY-----\s+[A-Za-z0-9+/]{20}"),
    re.compile(r"\b(?:AKIA|ASIA)[A-Z0-9]{16}\b"),
    re.compile(r"\bgh[pousr]_[A-Za-z0-9]{30,}\b"),
)
DEPENDENCIES = {
    "app/Exceptions/OfflineWorkspaceConflict.php",
    "app/Exceptions/ReportStateException.php", "app/Exceptions/Evidence/EvidenceException.php",
    "app/Exceptions/Evidence/EvidenceRejected.php", "app/Enums/ReportStatus.php",
    "app/Http/Controllers/Web/ReportController.php",
    "app/Http/Controllers/Web/Evidence/EvidencePageController.php",
    "app/Http/Controllers/Api/V1/EvidenceController.php",
    "app/Http/Requests/Evidence/StoreEvidenceRequest.php",
    "app/Http/Requests/Reports/StoreReportRequest.php",
    "app/Http/Requests/Reports/UpdateReportDraftRequest.php",
    "app/Models/OfflineDraft.php", "app/Models/Report.php", "app/Models/EvidenceItem.php",
    "app/Policies/ReportPolicy.php", "app/Policies/EvidenceItemPolicy.php",
    "app/Services/Reports/ReportService.php", "app/Services/Evidence/FileInspector.php",
    "app/Services/Evidence/EvidenceCipher.php", "app/Services/Evidence/EvidenceKeyring.php",
    "app/Observers/ReportDuplicateObserver.php", "app/Jobs/DetectDuplicateReportsJob.php",
    "app/Providers/DuplicateDetectionServiceProvider.php", "bootstrap/providers.php",
    "config/duplicate_detection.php", "config/evidence.php",
    "resources/js/offline/session.js", "resources/js/offline/storage.js",
    "resources/js/offline/workspace.js", "resources/js/offline/workspace-view.js",
    "resources/js/offline/sync.js", "resources/js/offline/association.js",
    "resources/js/offline/dialogs.js", "resources/js/offline/notifications.js",
    "resources/views/reports/partials/_form.blade.php", "routes/web.php",
    "lang/en/offline.php", "lang/bn/offline.php",
    "database/migrations/2026_11_12_183138_create_offline_drafts_table.php",
    "database/migrations/2026_12_11_100000_add_offline_submission_tracking.php",
    "database/migrations/2026_12_04_200100_create_reports_table.php",
    "database/migrations/2026_12_05_100100_create_evidence_items_table.php",
    "database/migrations/2026_12_05_100200_create_evidence_access_logs_table.php",
    "tests/Browser/offline-storage.html", "tests/Browser/offline-storage-extended.js",
    "tests/E2E/offline-baseline.spec.js", "tests/E2E/pwa-foundation.spec.js",
    "scripts/offline-browser-server.mjs", "scripts/offline-harness-server.mjs",
    "tests/Feature/CitizenAuthenticationTest.php", "tests/Feature/Evidence/EvidenceWebTest.php",
    "tests/Feature/Evidence/EvidenceApiTest.php", "phpunit.xml", "playwright.config.js",
    "tests/Feature/Evidence/Concerns/UsesEvidenceVault.php", "tests/TestCase.php",
    "database/factories/UserFactory.php",
    "package.json", "composer.json",
}

# Evidence needles are resolved against current files at export time, so line
# numbers remain accurate when corrective implementation changes during testing.
FINDINGS = {
    "H01": ("Credential form could submit a password in native GET navigation after initialization failure.",
            "Install a capture submission guard before credential controls become interactive; keep passwords disabled until handlers and genuine online authentication are available. Bound database deadlines fail closed; the simplified client no longer discovers legacy vaults.",
            [("resources/js/offline/simple-view.js", "submit"), ("resources/js/offline/simple.js", "credentialAvailability"), ("resources/js/offline/simple-storage.js", "function open")],
            ["credential", "initialization", "legacy discovery", "IndexedDB"]),
    "H02": ("Logout removed a remembered owner hint, making an existing legacy account vault unavailable for selection.",
            "Select account vaults using the numeric identity from normal authenticated server context, retaining passphrase verification and encrypted legacy format. Keep the recovery route available even when optional database enumeration fails.",
            [("resources/js/offline/workspace.js", "fetchContext"), ("resources/js/offline/storage.js", "vaultExists"), ("resources/js/offline/session.js", "fetchContext"), ("public/offline-legacy.html", "data-offline")],
            ["legacy", "logout"]),
    "H03": ("Email equality could reassign recovery rights to a newly registered account using an old address.",
            "Add immutable random account identities and version-2 identity-bound envelopes; validate durable identity during recovery and simplified synchronization. Email changes retain ownership; deletion/re-registration and revocation reject old recovery. Ambiguous email-only older workspaces and unbound historical provisional records remain encrypted and fail closed.",
            [("app/Models/User.php", "offlineAccountId"), ("app/Services/OfflineRecoveryService.php", "function recover"), ("app/Services/OfflineWorkspaceService.php", "private function authorize"), ("resources/js/offline/simple-storage.js", "sealIdentity"), ("database/migrations/2026_12_13_000100_add_durable_offline_account_identity.php", "function up")],
            ["same email", "account", "provisional", "email change", "identity"]),
    "M01": ("A delayed synchronization acknowledgement could strand or overwrite newer local revisions across tabs.",
            "Coordinate saves, editing leases and acknowledgement with per-report locks and revision checks. Reconcile acknowledgement metadata without accepting newer unsent content; version conflicts retain local content and offer an editable rebase using the same report UUID.",
            [("resources/js/offline/simple-storage.js", "reconcileServer"), ("resources/js/offline/simple-storage.js", "withReportLease"), ("resources/js/offline/simple-sync.js", "sentVersion")],
            ["two tabs", "version conflict", "acknowledgement"]),
    "M02": ("Metadata acknowledgement prematurely froze a rejected first attachment and prevented repair.",
            "Distinguish metadata from accepted evidence. Consult authoritative server state after uncertain responses and before repair, permit manifest correction while no evidence has been accepted, retain stable identifiers, and require submission confirmation again.",
            [("app/Services/OfflineWorkspaceService.php", "attachments_mutable"), ("resources/js/offline/simple-storage.js", "editRejected"), ("resources/js/offline/simple-sync.js", "authoritative")],
            ["rejected", "metadata acknowledgement", "repair"]),
    "M03": ("A delayed failed authentication response discarded report text and selected evidence entered while it was pending.",
            "Recheck generation and editing state after asynchronous authentication; preserve report controls, File objects and encryption context while clearing the temporary password. Resume through ordinary login without silently resetting input.",
            [("resources/js/offline/simple.js", "async function authenticate"), ("resources/js/offline/simple.js", "LOGIN_FAILED")],
            ["delayed", "authentication failure", "login"]),
    "M04": ("Dirty-form deferral retained credentials and active account access after a different authenticated account appeared.",
            "Process identity mismatch before dirty-form deferral, abort obsolete work, clear temporary credentials and visible report access immediately, and park unsaved input under its intended owner. Revalidate recovered-key sessions before displaying recovered reports.",
            [("resources/js/offline/simple.js", "suspendForAccountChange"), ("resources/js/offline/simple.js", "restoreSuspended"), ("resources/js/offline/simple-sync.js", "stop()")],
            ["account switch", "different account"]),
    "M05": ("Missing or empty established recovery material could silently generate an incompatible replacement identity.",
            "Make the public-key endpoint read-only; pin the existing key identifier in a database registry. Explicit clean-install provisioning uses exclusive locking and atomic encrypted-file publication and refuses existing material or registry state. Bound public-key cache freshness; restore original private key, APP_KEY and database identities together.",
            [("app/Services/OfflineRecoveryService.php", "provisionNewInstallation"), ("app/Services/OfflineRecoveryService.php", "registerIdentity"), ("app/Console/Commands/ProvisionOfflineRecoveryKey.php", "signature"), ("resources/js/offline/simple-storage.js", "freshPublicKey"), ("config/offline.php", "public_key_ttl_seconds")],
            ["key", "provision", "cache"]),
    "M06": ("Exception reporting could leak sensitive SQL bindings and request/report information into logs.",
            "Use a narrowly scoped sensitive-exception reporter across offline and report/evidence write paths. Log exception category, a correlation ID and safe error code; suppress unsafe exception serialization and sanitize sensitive error responses while retaining ordinary application logging.",
            [("app/Support/SensitiveExceptionReporter.php", "function report"), ("app/Http/Middleware/EnsureOfflineCitizen.php", "catch"), ("bootstrap/app.php", "SensitiveExceptionReporter")],
            ["sensitive", "synthetic", "database write"]),
    "M07": ("Evidence deletion could pass authorization before report submission and delete required evidence afterward.",
            "Re-read and lock report then evidence inside the deletion transaction, revalidate authorization/state there, and retain existing audit behavior. Isolated state-transition tests pass. " + MARIADB_BASELINE,
            [("app/Services/Evidence/EvidenceVaultService.php", "function delete"), ("tests/Integration/EvidenceDeletionRaceMySqlTest.php", "function test"), ("tests/Integration/Support/evidence-delete-worker.php", "EvidenceVaultService::class")],
            ["deletion", "delete", "mysql"]),
    "M08": ("A waiting worker update was lost during editing and controller changes lacked safe version coordination.",
            "Retain waiting updates, pause synchronization during transition, coordinate readiness across tabs, and provide save-and-reload behavior. Preserve form input and IndexedDB; cache only explicitly allowed public assets and never private authenticated responses.",
            [("resources/js/pwa.js", "update"), ("resources/js/offline/simple.js", "pauseForUpdate"), ("public/sw.js", "fetch")],
            ["update", "controller"]),
    "L01": ("One unreadable workspace or report could prevent healthy records from synchronizing.",
            "Catch individual envelope/record failures, retain the original ciphertext, show a recovery error, and continue healthy workspaces and reports without weakening authenticated encryption.",
            [("resources/js/offline/simple-storage.js", "CORRUPT_DRAFT"), ("resources/js/offline/simple-sync.js", "hint.corrupt"), ("resources/js/offline/simple.js", "ambiguous/unreadable")],
            ["corrupt"]),
    "L02": ("Documentation used an application port that opened a different browser-storage origin and omitted the required worker timeout.",
            "Use Laravel port 1366, FastAPI port 8001 and php artisan queue:work --timeout=80 in simplified-offline startup instructions; retain the established actual application origin.",
            [("docs/simplified-offline-reporting/README.md", "1366"), ("docs/simplified-offline-reporting/README.md", "timeout=80")],
            ["documentation"]),
    "L03": ("Form transitions and validation lacked focus/error associations and bilingual accessible labels.",
            "Manage focus when switching forms, connect field errors to labels and controls, maintain aria-invalid state, focus invalid fields, and localize page titles and accessible labels using the existing English/Bangla interface.",
            [("resources/js/offline/simple-view.js", "aria-describedby"), ("resources/js/offline/simple-view.js", "validateForm"), ("resources/js/offline/simple.js", "focus"), ("resources/js/offline/simple-i18n.js", "page_title")],
            ["focus", "Bangla", "bilingual", "validation"]),
}


class ExportError(Exception):
    pass


def git(*args: str, accepted: tuple[int, ...] = (0,)) -> bytes:
    result = subprocess.run(["git", "-c", "core.quotePath=false", *args], cwd=ROOT,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=False)
    if result.returncode not in accepted:
        raise ExportError("A required read-only Git command failed.")
    return result.stdout


def names(*args: str) -> set[str]:
    return {item.decode("utf-8") for item in git(*args).split(b"\0") if item}


def allowed(name: str) -> bool:
    path = PurePosixPath(name)
    if path.is_absolute() or "\\" in name or ":" in name or ".." in path.parts:
        return False
    if any(part.lower() in FORBIDDEN_PARTS for part in path.parts):
        return False
    if path.name.startswith(".env") or name.startswith(("public/build/", "public/storage/", "bootstrap/cache/")):
        return False
    return name in ROOT_FILES or name in AI_FILES or bool(path.parts and path.parts[0] in SOURCE_ROOTS and path.suffix.lower() in EXTENSIONS)


def source(name: str) -> bytes:
    if not allowed(name):
        raise ExportError("A source path outside the export allowlist was rejected.")
    path = ROOT / name
    if path.is_symlink() or not path.resolve().is_relative_to(ROOT):
        raise ExportError("A source symlink or escaping path was rejected.")
    data = path.read_bytes()
    decoded = data.decode("utf-8-sig")
    if any(pattern.search(decoded) for pattern in SECRET_PATTERNS):
        raise ExportError("Secret-like material was detected in source; inspect locally before export.")
    return data


def clean(value: object) -> str:
    """Sanitize retained runner output; never rewrite exported implementation code."""
    text = value if isinstance(value, str) else json.dumps(value, ensure_ascii=False, indent=2)
    text = re.sub(r"\x1b\[[0-?]*[ -/]*[@-~]", "", text)
    text = re.sub(r"-----BEGIN [^-]*PRIVATE KEY-----.*?-----END [^-]*PRIVATE KEY-----", "[REDACTED PRIVATE KEY]", text, flags=re.S)
    for pattern in SECRET_PATTERNS[1:]:
        text = pattern.sub("[REDACTED TOKEN]", text)
    text = re.sub(r'(?i)(["\']?(?:password|app_key|secret|csrf_token|authorization)["\']?\s*[:=]\s*)["\'][^"\'\r\n]*["\']', r'\1"[REDACTED]"', text)
    text = re.sub(r"(?i)([?&](?:password|secret|token)=)[^&\s]+", r"\1[REDACTED]", text)
    text = re.sub(r"(?i)(Bearer\s+)[A-Za-z0-9._~+/-]{16,}", r"\1[REDACTED]", text)
    return text.replace("\r\n", "\n")


def load_json(path: Path) -> object | None:
    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except (OSError, UnicodeError, json.JSONDecodeError):
        return None


def artifact_inventory() -> list[dict]:
    entries = []
    if not ARTIFACTS.exists():
        return entries
    for path in sorted(ARTIFACTS.rglob("*")):
        if path.is_file() and not path.is_symlink() and path.suffix.lower() in {".json", ".xml", ".txt", ".log"}:
            if any(part in {"node_modules", "storage", "test-results"} for part in path.relative_to(ARTIFACTS).parts):
                continue
            data = path.read_bytes()
            entries.append({"path": path.relative_to(ROOT).as_posix(), "bytes": len(data), "sha256": hashlib.sha256(data).hexdigest()})
    return entries


def collect_results(artifacts: list[dict]) -> tuple[list[dict], list[dict]]:
    runs: list[dict] = []
    commands: list[dict] = []
    seen_commands: set[str] = set()
    for entry in artifacts:
        path = ROOT / entry["path"]
        if path.suffix == ".xml":
            try:
                cases = ET.parse(path).findall(".//testcase")
            except ET.ParseError:
                continue
            if not cases:
                continue
            tests = []
            for case in cases:
                status = "failed" if case.find("failure") is not None or case.find("error") is not None else "skipped" if case.find("skipped") is not None else "passed"
                tests.append({"name": f"{case.get('classname', '')}::{case.get('name', '')}", "status": status})
            runs.append({"artifact": entry["path"], "type": "JUnit", "tests": tests,
                         **{status: sum(test["status"] == status for test in tests) for status in ("passed", "failed", "skipped")}})
        elif path.suffix == ".json":
            data = load_json(path)
            if isinstance(data, dict) and isinstance(data.get("suites"), list):
                tests = []

                def walk(suite: dict, prefix: str = "") -> None:
                    prefix = f"{prefix} {suite.get('title', '')}".strip()
                    for spec in suite.get("specs", []):
                        for test in spec.get("tests", []):
                            result = (test.get("results") or [{}])[-1]
                            status = result.get("status", "unknown")
                            tests.append({"name": f"{prefix} {spec.get('title', '')} [{test.get('projectName', '')}]".strip(), "status": status})
                    for child in suite.get("suites", []):
                        walk(child, prefix)

                for suite in data["suites"]:
                    walk(suite)
                runs.append({"artifact": entry["path"], "type": "Playwright", "tests": tests, "reported_stats": data.get("stats", {}),
                             **{status: sum(test["status"] == status or (status == "failed" and test["status"] in {"timedOut", "interrupted"}) for test in tests) for status in ("passed", "failed", "skipped")}})
            values = data if isinstance(data, list) else [data]
            for value in values:
                if isinstance(value, dict) and isinstance(value.get("command"), str):
                    signature = entry["path"] + "\n" + value["command"]
                    if signature not in seen_commands:
                        seen_commands.add(signature)
                        commands.append({"artifact": entry["path"], **value})
        elif path.name.endswith("command.txt"):
            command = path.read_text(encoding="utf-8-sig").strip()
            result_path = path.with_name(path.name.replace("command.txt", "result.json"))
            result = load_json(result_path)
            if isinstance(result, dict) and result.get("command") == command:
                continue  # Its exact command/exit pair is indexed from result.json.
            code_path = path.with_name("exit-code.txt")
            code = (code_path.read_text(encoding="utf-8-sig").strip() or "not separately recorded") if code_path.exists() else "not separately recorded"
            commands.append({"artifact": entry["path"], "command": command,
                             "exit_code": result.get("exit_code", code) if isinstance(result, dict) else code})
    return runs, commands


def ref(name: str, needle: str) -> str:
    path = ROOT / name
    if not path.exists():
        return f"`{name}` (not present)"
    lines = path.read_text(encoding="utf-8-sig").splitlines()
    index = next((index for index, line in enumerate(lines, 1) if needle in line), None)
    return f"`{name}:{index}` (`{needle}`)" if index else f"`{name}` (current complete source; `{needle}` lookup requires manual review)"


def statuses(summary: dict) -> dict[str, str]:
    result = {key: "PARTIAL" if key == "M07" else "FIXED" for key in FINDINGS}
    overrides = summary.get("findings", {})
    if isinstance(overrides, dict):
        for key, value in overrides.items():
            value = value.get("status") if isinstance(value, dict) else value
            if key in result and value in {"FIXED", "PARTIAL", "NOT FIXED"}:
                result[key] = value
    return result


def table_cell(value: object) -> str:
    return clean(value).replace("|", "\\|").replace("\n", " ")


def result_text(summary: dict, runs: list[dict], commands: list[dict], artifacts: list[dict]) -> str:
    text = ["SIMPLIFIED OFFLINE CORRECTIONS — RETAINED TEST EVIDENCE", "",
            "Only newly retained correction-session runs below are evidence of execution. Earlier attempts and reruns remain separate; do not add them together as unique tests.",
            "No full project/Python test suite or AI-model download was run for these corrections.", "",
            "FINAL HEADLINE SUMMARY (supplied after verification)",
            clean(summary) if summary else "PENDING: final-summary.json has not been supplied; no final totals are claimed.", "",
            "EXACT RECORDED COMMANDS AND EXIT CODES"]
    for index, command in enumerate(commands, 1):
        text += ["", f"[{index}] {command['artifact']}", clean(command.get("command", "")),
                 "Result: " + clean({key: value for key, value in command.items() if key not in {"artifact", "command", "tests"}})]
    text += ["", "PER-RUN MACHINE-READABLE RESULTS AND TEST NAMES"]
    for run in runs:
        text += ["", run["artifact"], f"{run['type']}: {run['passed']} passed; {run['failed']} failed; {run['skipped']} skipped."]
        if "reported_stats" in run:
            text.append("Runner stats: " + clean(run["reported_stats"]))
        text += [f"  {test['status'].upper()}: {clean(test['name'])}" for test in run["tests"]]
    text += ["", "RETAINED EVIDENCE MANIFEST (raw artifacts remain local; hashes cover retained original bytes)"]
    text += [f"{entry['path']} | {entry['bytes']} bytes | SHA256 {entry['sha256']}" for entry in artifacts]
    text += ["", "Retained transcript/log files contain exact runner output. This compact report lists commands, exact machine-readable outcomes, test names and immutable artifact hashes; it does not substitute historical claims for executed tests.",
             "The MySQL race test requires the explicitly isolated opt-in schema. A skipped gate or SQLite pass does not prove MySQL locking behavior.", ""]
    return "\n".join(text)


def main_report(summary: dict, runs: list[dict], commands: list[dict], changed: dict[str, str], stamp: str, head: str, baseline: str) -> str:
    state = statuses(summary)
    counts = {value: sum(status == value for status in state.values()) for value in ("FIXED", "PARTIAL", "NOT FIXED")}
    text = ["# Simplified offline reporting correction report", "", f"Generated {stamp}. Branch `{BRANCH}`; HEAD `{head}`; baseline `{BASELINE}` `{baseline}`.", "",
            f"Finding disposition: **{counts['FIXED']} fixed, {counts['PARTIAL']} partial, {counts['NOT FIXED']} not fixed**. These are correction dispositions, not a production-readiness claim.", "",
            "The current repository is authoritative. This work addresses the original fourteen findings through targeted changes and regression tests; it does not repeat the earlier comprehensive inspection. All work remains uncommitted. No commit, push, merge, reset, destructive development migration, real-account deletion, browser-draft clearing, established-key rotation or environment overwrite was authorized or performed by this exporter.", "",
            "## Final execution summary", "",
            clean(summary.get("tests", "PENDING: final test totals have not been supplied.")), "",
            "Build: " + clean(summary.get("build", "PENDING: final build result has not been supplied.")), "",
            "All attempts and reruns, exact commands, exit codes, test names and retained artifacts are listed in `SIMPLIFIED_OFFLINE_TEST_RESULTS.txt`. Earlier failed or interrupted attempts remain visible; latest successful reruns do not erase them.", ""]
    cleanup_document = "docs/simplified-offline-reporting/FINAL_UI_CLEANUP.md"
    if (ROOT / cleanup_document).is_file():
        cleanup_text = clean(source(cleanup_document).decode("utf-8-sig"))
        text += ["## Final UI cleanup and Windows dependency correction", "",
                 f"Current correction scope and validation: [{cleanup_document}](../{cleanup_document}).", "",
                 re.sub(r"^(#{1,4}) ", r"##\1 ", cleanup_text, flags=re.M), ""]
    final_document = "docs/simplified-offline-reporting/FINAL_TARGETED_CORRECTION.md"
    if (ROOT / final_document).is_file():
        final_text = clean(source(final_document).decode("utf-8-sig"))
        text += ["## Final targeted enrollment correction", "",
                 f"Current root causes, security design, enrollment/recovery behavior, targeted results, migration requirements, limitations and manual retest procedure are retained in [{final_document}](../{final_document}) and reproduced below.", "",
                 re.sub(r"^(#{1,4}) ", r"##\1 ", final_text, flags=re.M), ""]
    text += ["## Original correction findings", ""]
    for key, (problem, correction, locations, terms) in FINDINGS.items():
        text += [f"### {key} — {state[key]}", "", f"Original problem: {problem}", "", f"Correction: {correction}", "",
                 "Changed files/functions and supporting current source lines:", ""]
        text += ["- " + ref(name, needle) for name, needle in locations]
        matches = []
        for run in runs:
            matching = [test for test in run["tests"] if any(term.lower() in test["name"].lower() for term in terms)]
            if matching:
                matches.append(f"`{run['artifact']}`: " + ", ".join(f"{test['status']} — {test['name']}" for test in matching[:6])
                               + (f"; {len(matching) - 6} further matching tests in full inventory" if len(matching) > 6 else ""))
        text += ["", "Targeted test evidence (name-based index; the full result inventory remains authoritative):", ""]
        text += ["- " + clean(match) for match in matches] if matches else ["- No directly matching executed test name was found in retained runner artifacts. Use the exact test inventory and source; no runtime pass is inferred from source inspection."]
        if key == "H03":
            text += ["", "Compatibility limitation: old email-only simplified envelopes cannot establish historic account ownership and are intentionally preserved without automatic decryption or reassignment. Unauthenticated provisional entry proves no identity; a lost unbound in-memory key has no email-only recovery. See `RECOVERY_POLICY.md` and the current client binding gates."]
        elif key == "M05":
            text += ["", "Operational requirement: restore the exact established encrypted private key, its protecting APP_KEY/required previous keys and database recovery registry/account identities together. Public-key expiry is a freshness boundary and never authorizes private-key replacement."]
        elif key == "M07":
            text += ["", MARIADB_BASELINE]
        text.append("")
    text += ["## Migration and setup", "",
             "No new migration is required by the final enrollment correction. The existing additive forward-only prerequisite is `database/migrations/2026_12_13_000100_add_durable_offline_account_identity.php`: durable account IDs/revocation state and the recovery-key identity registry, with existing reports/evidence preserved. If not already installed, apply it through the normal separately approved deployment process. This correction task did not run it against the development database.", "",
             "Existing valid recovery key material is adopted without rewriting it. Only a genuinely clean installation that has never held encrypted offline reports uses `php artisan offline:provision-recovery-key --new-install` once after migration. Established installations with missing/empty/corrupt material must restore original backups. Preserve the current APP_KEY and recovery private key.", "",
             "Established startup commands remain Laravel `php artisan serve --host=127.0.0.1 --port=1366`, FastAPI on port `8001`, and `php artisan queue:work --timeout=80`. Disposable browser test ports are test-only and do not change the application storage origin.", "",
             "## Preserved workflow and features", "",
             "Login → Create Report → Save Draft or Submit → Internet Reconnection → Authentication → Automatic Synchronization → My Reports. No new mandatory vault/passphrase/association/synchronization-authority screen is introduced. Legacy recovery retains its original passphrase. Encrypted Evidence Vault and the existing report/evidence lifecycle, submission observer and duplicate-detection integration remain in use.", "",
             "The online form bridge preserves input through an uncertain/lost POST response and reuses the client UUID for server adoption/idempotency. Retained targeted tests, rather than a broad unaffected-feature inspection, establish the tested behavior. See current bridge/service source and the exact test inventory for scope.", "",
             "## Remaining limitations and readiness", "",
             "- " + MARIADB_BASELINE,
             "- Ambiguous older email-only workspaces remain encrypted; no safe ownership history can be reconstructed automatically.",
             "- An unbound provisional session cannot be reopened by email after its in-memory key is lost. Browser eviction/profile loss and lost original recovery backups can prevent recovery.",
             "- Synchronization requires an open/reopened supported browser, reachable application and genuine authentication; closed-browser delivery and broad production regression coverage are not claimed.",
             "- Independent full regression, accessibility/manual bilingual review and deployment/restore testing remain outside these focused correction runs."]
    limitations = summary.get("limitations", [])
    if isinstance(limitations, list):
        text += ["- " + clean(value) for value in limitations]
    text += ["", clean(summary.get("readiness", "Not assessed as production-ready. Complete independent regression and deployment/restore review before making a release decision; distinguish supplied baseline evidence from this final session's reruns.")), "",
             "## Complete changed-file manifest", "", "| State | File |", "|---|---|"]
    text += [f"| {status} | `{name}` |" for name, status in sorted(changed.items())]
    text += ["", "The source appendix includes complete current created/modified source plus targeted unchanged verification dependencies. The diff report includes the full tracked baseline diff and full additive patches for every allowlisted new source file. Environment/private/runtime/generated data and machine-local secrets are excluded.", ""]
    return "\n".join(text)


def source_report(files: dict[str, bytes], changed: dict[str, str], stamp: str) -> str:
    text = ["# Simplified offline reporting — updated complete source", "", f"Generated {stamp}. Current files, not excerpts. Original line numbers start at 1 within each complete file block.", "",
            "Raw-byte hashes describe on-disk files. Text is decoded as UTF-8 with BOM removed and CRLF normalized. No security implementation logic is deliberately omitted. Only allowlisted application/test/documentation source is included; no environment file, private key, database, evidence, browser record or generated build is exported.", "",
            "## Inventory", "", "| File | State | Bytes | SHA256 |", "|---|---|---:|---|"]
    for name, data in sorted(files.items()):
        text.append(f"| `{name}` | {changed.get(name, 'Unchanged dependency')} | {len(data)} | `{hashlib.sha256(data).hexdigest()}` |")
    for name, data in sorted(files.items()):
        decoded = data.decode("utf-8-sig").replace("\r\n", "\n")
        fence = "`" * max(3, max((len(match.group()) + 1 for match in re.finditer(r"`{3,}", decoded)), default=3))
        language = {".php": "php", ".js": "javascript", ".mjs": "javascript", ".py": "python", ".html": "html", ".css": "css", ".json": "json", ".md": "markdown", ".xml": "xml"}.get(Path(name).suffix, "text")
        text += ["", f"## {name}", "", f"State: {changed.get(name, 'Unchanged dependency')}; SHA256 `{hashlib.sha256(data).hexdigest()}`.", "", fence + language, decoded[:-1] if decoded.endswith("\n") else decoded, fence]
    return "\n".join(text) + "\n"


def diff_report(changed: dict[str, str], untracked: set[str], files: dict[str, bytes], stamp: str, head: str, baseline: str) -> str:
    text = ["SIMPLIFIED OFFLINE CORRECTIONS — COMPLETE BASELINE DIFFERENCES", f"Generated: {stamp}", f"Branch: {BRANCH}", f"HEAD: {head}", f"Baseline: {BASELINE} {baseline}", "",
            "READ-ONLY COMMANDS: git diff --no-ext-diff --no-textconv --binary module-2 --; git ls-files --others --exclude-standard", "",
            "COMPLETE CHANGED-FILE MANIFEST", "State\tFile"]
    text += [f"{state}\t{name}" for name, state in sorted(changed.items())]
    text += ["", "COMPLETE TRACKED DIFF AGAINST module-2", ""]
    patch = git("diff", "--no-ext-diff", "--no-textconv", "--binary", BASELINE, "--").decode("utf-8")
    if any(pattern.search(patch) for pattern in SECRET_PATTERNS):
        raise ExportError("Secret-like content was detected in the tracked patch.")
    text.append(patch)
    text += ["", "COMPLETE ADDITIVE PATCHES FOR NEW UNTRACKED SOURCE FILES", ""]
    for name in sorted(untracked):
        decoded = files[name].decode("utf-8-sig").replace("\r\n", "\n")
        patch = "".join(difflib.unified_diff([], decoded.splitlines(keepends=True), fromfile="/dev/null", tofile="b/" + name))
        if not patch.endswith("\n"):
            patch += "\n\\ No newline at end of file\n"
        text += [f"diff --git a/{name} b/{name}", "new file mode 100644", patch]
    return "\n".join(text) + "\n"


def generate(summary_path: Path | None = None) -> None:
    if git("branch", "--show-current").decode().strip() != BRANCH:
        raise ExportError("Refusing to export from an unexpected branch.")
    git("check-ignore", "-q", "review/.correction-export-check")
    tracked = names("diff", "--name-only", "-z", BASELINE, "--")
    untracked_all = names("ls-files", "--others", "--exclude-standard", "-z")
    if any(not allowed(name) for name in tracked):
        raise ExportError("A tracked change is outside the sanitized source allowlist; review it before exporting.")
    untracked = {name for name in untracked_all if allowed(name)}
    changed = {name: "D" if not (ROOT / name).exists() else "M" for name in tracked}
    changed.update({name: "A (untracked)" for name in untracked})
    selected = {name for name in tracked | untracked | DEPENDENCIES if (ROOT / name).is_file()}
    files = {name: source(name) for name in sorted(selected)}
    if summary_path is not None and not summary_path.resolve().is_relative_to(ARTIFACTS.resolve()):
        raise ExportError("The summary must be inside the local correction artifact directory.")
    summary_source = summary_path or ARTIFACTS / "final-summary.json"
    summary = load_json(summary_source)
    summary = summary if isinstance(summary, dict) else {}
    artifacts = artifact_inventory()
    runs, commands = collect_results(artifacts)
    for item in summary.get("commands", []):
        if isinstance(item, dict) and "command" in item:
            commands.append({"artifact": summary_source.resolve().relative_to(ROOT).as_posix(), **item})
    try:
        stamp = datetime.now(ZoneInfo("Asia/Dhaka")).strftime("%Y-%m-%d %H:%M:%S Asia/Dhaka")
    except ZoneInfoNotFoundError:
        from datetime import timedelta, timezone
        stamp = datetime.now(timezone(timedelta(hours=6))).strftime("%Y-%m-%d %H:%M:%S Asia/Dhaka")
    head = git("rev-parse", "HEAD").decode().strip()
    baseline = git("rev-parse", BASELINE).decode().strip()
    outputs = (
        main_report(summary, runs, commands, changed, stamp, head, baseline),
        source_report(files, changed, stamp),
        diff_report(changed, untracked, files, stamp, head, baseline),
        result_text(summary, runs, commands, artifacts),
    )
    REVIEW.mkdir(exist_ok=True)
    for name, value in zip(OUTPUT_NAMES, outputs, strict=True):
        (REVIEW / name).write_text(value, encoding="utf-8", newline="\n")
    print(json.dumps({"reports": [{"path": str(REVIEW / name), "bytes": (REVIEW / name).stat().st_size} for name in OUTPUT_NAMES],
                      "source_files": len(files), "changed_files": len(changed), "runner_artifacts": len(runs)}, ensure_ascii=False))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--generate", action="store_true", help="Generate the four reports after verification is complete")
    parser.add_argument("--summary", type=Path, help="Use a specific local correction-artifact summary without replacing earlier summaries")
    options = parser.parse_args()
    if not options.generate:
        parser.print_help()
        sys.exit(0)
    try:
        generate(options.summary)
    except (ExportError, OSError, UnicodeError) as error:
        print(f"Correction export stopped: {type(error).__name__}. Inspect the exporter guard locally; no secret values are printed.", file=sys.stderr)
        sys.exit(1)
