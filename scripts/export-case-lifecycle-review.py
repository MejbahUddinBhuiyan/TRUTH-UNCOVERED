"""Build the four requested sanitized case-lifecycle review documents.

Run only after final verification and final-summary.json are complete::

    python scripts/export-case-lifecycle-review.py --generate

The exporter reads Git, selected source, the final metadata, and named JUnit
attributes. It never runs tests, changes Git, reads database/report/evidence
contents, or includes raw runner logs. Only the four fixed review outputs are
replaced. Existing review evidence and all other artifacts are retained.
"""

from __future__ import annotations

import argparse
from datetime import datetime, timedelta, timezone
import difflib
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET


ROOT = Path(__file__).resolve().parents[1]
BRANCH = "feature/case-lifecycle-follow-up"
BASELINE = "576ccec"
BASELINE_COMMIT = "576ccecd7e36311fc84172235fc6510bc3954744"
SUMMARY = "review/case-lifecycle-follow-up/final-summary.json"
OUTPUTS = (
    "CASE_LIFECYCLE_REVIEW_REPORT.md",
    "CASE_LIFECYCLE_UPDATED_SOURCE.md",
    "CASE_LIFECYCLE_GIT_DIFF.txt",
    "CASE_LIFECYCLE_TEST_RESULTS.txt",
)
SOURCE_ROOTS = {"app", "database", "docs", "lang", "resources", "routes", "scripts", "tests"}
ROOT_FILES = {
    ".editorconfig", ".gitattributes", ".gitignore", "README.md", "LICENSE", "artisan",
    "composer.json", "composer.lock", "package.json", "package-lock.json", "phpunit.xml",
    "playwright.config.js", "playwright.corrections.config.js", "vite.config.js",
}
EXTENSIONS = {
    ".php", ".js", ".mjs", ".css", ".html", ".json", ".md", ".py", ".xml",
    ".ini", ".toml", ".txt", ".yml", ".yaml", ".ps1", ".cnf", ".webmanifest",
}
DEPENDENCIES = {
    "app/Enums/ReportStatus.php", "app/Models/ReportStatusHistory.php",
    "app/Http/Resources/Reports/ReportResource.php",
    "app/Http/Resources/Reports/ReportStatusHistoryResource.php",
    "app/Policies/EvidenceItemPolicy.php", "app/Services/Evidence/EvidenceVaultService.php",
    "app/Services/OfflineWorkspaceService.php", "public/sw.js",
    "resources/views/evidence/partials/_report-panel.blade.php",
}
FORBIDDEN_PARTS = {
    ".git", ".aws", ".codex", ".agents", "vendor", "node_modules", ".venv", "venv",
    "storage", "review", "reviews", "__pycache__", "uploads", "sessions", "logs",
    "evidence", "private", "secrets", "credentials", "fixtures-private",
    ".cache", ".pytest_cache", ".mypy_cache", ".ruff_cache", ".phpunit.cache",
    "test-results", "playwright-report", "browser-profile", "browser-profiles",
}
# Evidence implementation directories are source code, never stored evidence.
SOURCE_EVIDENCE_PREFIXES = (
    "app/Services/Evidence/", "app/Exceptions/Evidence/", "app/Http/Controllers/Web/Evidence/",
    "app/Http/Requests/Evidence/", "resources/views/evidence/", "tests/Feature/Evidence/",
)
FORBIDDEN_NAMES = {"localadminseeder.php", "auth.json", "credentials.json", "id_rsa", "id_ed25519", ".npmrc", ".pypirc"}
SECRET_KEY = re.compile(r"PASSWORD|SECRET|TOKEN|(?:^|_)KEY(?:_|$)|CREDENTIAL", re.I)
ENV_LINE = re.compile(r"^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)\s*=\s*(.*?)\s*$")
SECRET_PATTERNS = (
    re.compile(rb"-----BEGIN (?:RSA |EC |OPENSSH |ENCRYPTED )?PRIVATE KEY-----\r?\n"),
    re.compile(rb"\b(?:AKIA|ASIA)[A-Z0-9]{16}\b"),
    re.compile(rb"\bgh[pousr]_[A-Za-z0-9]{30,}\b"),
    re.compile(rb"\bgithub_pat_[A-Za-z0-9_]{40,}\b"),
    re.compile(rb"\bxox[baprs]-[A-Za-z0-9-]{20,}\b"),
    re.compile(rb"\bsk-(?:proj-|svcacct-)?[A-Za-z0-9_-]{32,}\b"),
    re.compile(rb"(?i)\bBearer\s+[A-Za-z0-9._~+/-]{24,}"),
    re.compile(rb"\beyJ[A-Za-z0-9_-]{16,}\.[A-Za-z0-9_-]{16,}\.[A-Za-z0-9_-]{16,}\b"),
)
DOCS = (
    "docs/case-lifecycle-follow-up/PROGRESS.md",
    "docs/case-lifecycle-follow-up/SECURITY_REVIEW.md",
    "docs/case-lifecycle-follow-up/MYSQL_CONCURRENCY.md",
    "docs/case-lifecycle-follow-up/MYSQL_CONCURRENCY_TESTING.md",
)


class ExportError(Exception):
    """Fixed, content-free diagnostics never disclose rejected material."""


def git(*args: str, accepted: tuple[int, ...] = (0,)) -> bytes:
    result = subprocess.run(
        ["git", "-c", "core.quotePath=false", "--no-optional-locks", *args],
        cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=False,
    )
    if result.returncode not in accepted:
        raise ExportError("A required read-only Git inspection failed.")
    return result.stdout


def safe_name(name: str) -> bool:
    path = PurePosixPath(name)
    return bool(re.fullmatch(r"[A-Za-z0-9_.@+/-]+", name)) and not path.is_absolute() and path.as_posix() == name and all(
        part not in {"", ".", ".."} and part == part.rstrip(" .")
        and not re.fullmatch(r"(?i)(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\..*)?", part)
        for part in path.parts
    )


def checked_path(name: str, *, missing: bool = False, directory: bool = False) -> Path:
    if not safe_name(name):
        raise ExportError("An unsafe or escaping review path was rejected.")
    path = ROOT / name
    current = ROOT
    for part in PurePosixPath(name).parts:
        current /= part
        if not current.exists() and not current.is_symlink():
            if missing:
                break
            raise ExportError("A required selected file is missing.")
        item = current.lstat()
        if stat.S_ISLNK(item.st_mode) or getattr(item, "st_file_attributes", 0) & getattr(stat, "FILE_ATTRIBUTE_REPARSE_POINT", 0):
            raise ExportError("A symbolic link or Windows reparse point was rejected.")
    if not path.resolve().is_relative_to(ROOT):
        raise ExportError("A selected path resolves outside the workspace.")
    if path.exists() and not (path.is_dir() if directory else path.is_file()):
        raise ExportError("A selected entry has an unexpected file type.")
    return path


def allowed(name: str) -> bool:
    if not safe_name(name):
        return False
    path = PurePosixPath(name)
    parts = tuple(part.casefold() for part in path.parts)
    if path.name.casefold().startswith((".env", "credentials.", ".npmrc", ".pypirc")) or parts[-1] in FORBIDDEN_NAMES:
        return False
    source_evidence = name.startswith(SOURCE_EVIDENCE_PREFIXES)
    if any(part in FORBIDDEN_PARTS and not (part == "evidence" and source_evidence) for part in parts):
        return False
    if any(part.startswith(".") for part in parts[1:]):
        return False
    if name in ROOT_FILES or name in DEPENDENCIES:
        return True
    return parts[0] in SOURCE_ROOTS and path.suffix.casefold() in EXTENSIONS


def environment_secrets() -> set[bytes]:
    """Only keep local secret values in memory. Never export environment files."""
    values: set[bytes] = set()
    for name in (".", "ai-service"):
        directory = ROOT if name == "." else checked_path(name, directory=True)
        for candidate in directory.glob(".env*"):
            if candidate.name == ".env.example":
                continue
            relative = candidate.relative_to(ROOT).as_posix()
            candidate = checked_path(relative)
            for line in candidate.read_text(encoding="utf-8-sig").splitlines():
                match = ENV_LINE.match(line)
                if not match or not SECRET_KEY.search(match[1]):
                    continue
                value = match[2].strip()
                if len(value) >= 2 and value[0] in "\"'" and value[-1] == value[0]:
                    value = value[1:-1]
                else:
                    value = re.split(r"\s+#", value, maxsplit=1)[0]
                if not value or value.casefold() in {"null", "none", "false", "true", "change-me", "changeme"} or value.startswith(("${", "your-", "<")):
                    continue
                values.add(value.encode("utf-8"))
                if value.startswith("base64:"):
                    values.add(value[7:].encode("utf-8"))
    return values


def inspect(data: bytes, secrets: set[bytes]) -> None:
    if any(value in data for value in secrets) or any(pattern.search(data) for pattern in SECRET_PATTERNS):
        raise ExportError("Secret-like material matched a safety check; no review documents were published.")


def read_source(name: str, secrets: set[bytes]) -> bytes:
    if not allowed(name):
        raise ExportError("A selected source is outside the export allowlist.")
    data = checked_path(name).read_bytes()
    if b"\0" in data:
        raise ExportError("A selected source is binary; source-only export stopped.")
    data.decode("utf-8")
    inspect(data, secrets)
    return data


def digest_file(path: Path) -> dict:
    digest = hashlib.sha256()
    size = 0
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
            size += len(chunk)
    return {"bytes": size, "sha256": digest.hexdigest()}


def evidence_path(name: str) -> Path:
    if not name.startswith("review/case-lifecycle-follow-up/") or PurePosixPath(name).suffix.lower() not in {".xml", ".json", ".txt", ".log", ".png"}:
        raise ExportError("A test evidence path is outside the designated retained evidence directory.")
    return checked_path(name)


def junit_result(name: str) -> dict:
    path = evidence_path(name)
    if path.suffix.lower() != ".xml" or path.stat().st_size > 100 * 1024 * 1024:
        raise ExportError("A named JUnit file is not an acceptable XML result.")
    data = path.read_bytes()
    if b"<!DOCTYPE" in data.upper() or b"<!ENTITY" in data.upper():
        raise ExportError("A JUnit file contains unsupported XML declarations.")
    tree = ET.fromstring(data)
    tests = []
    for case in tree.iter("testcase"):
        status = "error" if case.find("error") is not None else "failed" if case.find("failure") is not None else "skipped" if case.find("skipped") is not None else "passed"
        tests.append({"name": (case.get("classname", case.get("class", "")) + "::" + case.get("name", "")).strip(":"),
                      "status": status, "assertions": case.get("assertions"), "seconds": case.get("time")})
    if not tests:
        raise ExportError("A named JUnit file contains no test results.")
    assertions = sum(int(item["assertions"]) for item in tests) if all(str(item["assertions"]).isdigit() for item in tests) else None
    return {"path": name, "tests": tests, "assertions": assertions,
            **{key: sum(item["status"] == key for item in tests) for key in ("passed", "failed", "error", "skipped")}}


def load_summary(secrets: set[bytes]) -> tuple[dict, dict[str, dict], dict[str, dict]]:
    data = checked_path(SUMMARY).read_bytes()
    inspect(data, secrets)
    summary = json.loads(data.decode("utf-8-sig"))
    if not isinstance(summary, dict) or summary.get("schema_version") != 1 or summary.get("finalized") is not True:
        raise ExportError("Final verified summary metadata is required before generation.")
    for key in ("executive_summary", "mysql_validation", "migration_status"):
        if not isinstance(summary.get(key), str) or not summary[key].strip():
            raise ExportError("The final summary is missing required assessment text.")
    requirements = summary.get("requirements", {})
    if not isinstance(requirements, dict):
        raise ExportError("The SRS assessments must be a mapping.")
    for key in (f"FR-2.{index}" for index in range(1, 6)):
        item = requirements.get(key, {})
        if not isinstance(item, dict) or item.get("status") not in {"PASS", "PARTIAL", "FAIL"} or not isinstance(item.get("assessment"), str) or not item["assessment"].strip():
            raise ExportError("Every SRS requirement needs an explicit final assessment.")
        for name in item.get("evidence", []):
            if not isinstance(name, str) or not allowed(name):
                raise ExportError("An SRS evidence reference is outside the source allowlist.")
            checked_path(name)
    runs = summary.get("runs")
    if not isinstance(runs, list) or not runs:
        raise ExportError("Exact executed commands and results must be supplied.")
    junit: dict[str, dict] = {}
    evidence: dict[str, dict] = {}
    seen = set()
    for run in runs:
        if not isinstance(run, dict) or not all(isinstance(run.get(key), str) and run[key].strip() for key in ("id", "label", "command", "suite_type")):
            raise ExportError("An executed run is missing its identity or exact command.")
        if run["id"] in seen or run.get("suite_type") not in {"full_laravel", "targeted_laravel", "browser", "check", "other"}:
            raise ExportError("Run identities or suite classifications are invalid.")
        seen.add(run["id"])
        if type(run.get("exit_code")) is not int:
            raise ExportError("Each executed run needs its actual exit code.")
        for field in ("passed", "failed", "errors", "skipped", "assertions", "duration_seconds"):
            value = run.get(field)
            if value is not None and (type(value) not in (int, float) or value < 0):
                raise ExportError("A run count or duration has an invalid value.")
        for name in run.get("junit_paths", []):
            if name not in junit:
                junit[name] = junit_result(name)
        named_results = [junit[name] for name in set(run.get("junit_paths", []))]
        if named_results:
            for field, xml_field in (("passed", "passed"), ("failed", "failed"), ("errors", "error"), ("skipped", "skipped")):
                if run.get(field) is not None and run[field] != sum(item[xml_field] for item in named_results):
                    raise ExportError("An executed run count disagrees with its named JUnit evidence.")
            if run.get("assertions") is not None and all(item["assertions"] is not None for item in named_results):
                if run["assertions"] != sum(item["assertions"] for item in named_results):
                    raise ExportError("An assertion count disagrees with its named JUnit evidence.")
        for name in set(run.get("junit_paths", []) + run.get("evidence_paths", [])):
            if name not in evidence:
                evidence[name] = digest_file(evidence_path(name))
    for key in ("initial_failures", "corrections", "visual_checks", "limitations", "remaining_risks", "manual_testing"):
        if not isinstance(summary.get(key, []), list) or not all(isinstance(item, str) for item in summary.get(key, [])):
            raise ExportError("A final-summary detail list has an invalid type.")
    return summary, junit, evidence


def selection(secrets: set[bytes]) -> tuple[dict[str, str], dict[str, bytes], bytes, str]:
    changed: dict[str, str] = {}
    parts = [part for part in git("diff", "--name-status", "--no-renames", "-z", BASELINE_COMMIT, "--").split(b"\0") if part]
    if len(parts) % 2:
        raise ExportError("The baseline change inventory could not be decoded.")
    for index in range(0, len(parts), 2):
        name = parts[index + 1].decode("utf-8")
        if allowed(name):
            changed[name] = parts[index].decode("ascii")
    tracked_changed = sorted(changed)
    for item in git("ls-files", "--others", "--exclude-standard", "-z").split(b"\0"):
        if item and allowed(name := item.decode("utf-8")):
            changed[name] = "untracked new"
    sources: dict[str, bytes] = {}
    for name in sorted(set(changed) | DEPENDENCIES):
        path = checked_path(name, missing=True)
        if not path.exists():
            if name in changed and changed[name] != "D":
                raise ExportError("A selected changed source disappeared during export.")
            continue
        sources[name] = read_source(name, secrets)
    if len({name.casefold() for name in sources}) != len(sources):
        raise ExportError("The source selection contains duplicate Windows paths.")
    patch = git("diff", "--no-ext-diff", "--no-textconv", "--full-index", "--no-renames", "--binary", BASELINE_COMMIT, "--", *tracked_changed) if tracked_changed else b""
    for name in sorted(changed):
        if changed[name] != "untracked new":
            continue
        content = sources[name].decode("utf-8").replace("\r\n", "\n")
        block = f"diff --git a/{name} b/{name}\nnew file mode 100644\n"
        if not content:
            block += "index 0000000..e69de29\n"
        else:
            block += "".join(difflib.unified_diff([], content.splitlines(keepends=True), fromfile="/dev/null", tofile=f"b/{name}"))
            if not block.endswith("\n"):
                block += "\n\\ No newline at end of file\n"
        patch += block.encode("utf-8")
    inspect(patch, secrets)
    status = git("status", "--short", "--branch", "--untracked-files=all", "--", *sorted(set(changed) | set(sources))).decode("utf-8")
    return changed, sources, patch, status


def fence(text: str, language: str = "text") -> str:
    length = max([3] + [len(item) for item in re.findall(r"`+", text)]) + 1
    marker = "`" * length
    return f"{marker}{language}\n{text}" + ("" if text.endswith("\n") else "\n") + marker


def cell(value: object) -> str:
    return str(value).replace("|", "\\|").replace("\r", " ").replace("\n", " ")


def display(value: object) -> str:
    return "not separately recorded" if value is None else str(value)


def bullets(values: list[str], empty: str = "None separately recorded.") -> str:
    return "\n".join("- " + value for value in values) if values else empty


def test_results(summary: dict, junit: dict[str, dict], evidence: dict[str, dict]) -> str:
    lines = ["CASE LIFECYCLE — EXECUTED TESTS AND CHECKS", "", "Supplied pre-feature baseline: 549 Laravel tests / 3702 assertions (not a new execution).",
             "Full, targeted, initial and final runs remain separate. Overlapping runs must not be added as unique tests.",
             "Commands/results below come from finalized metadata. JUnit extraction includes names, statuses and count attributes only; failure bodies, request data and raw logs are excluded.", ""]
    for run in summary["runs"]:
        lines += [f"[{run['id']}] {run['label']}", f"Phase: {run.get('phase', 'not recorded')}; suite: {run['suite_type']}; final run: {run.get('final', False)}",
                  "Command: " + run["command"], "Exit code: " + str(run["exit_code"]), "Duration seconds: " + display(run.get("duration_seconds")),
                  "; ".join(f"{field}: {display(run.get(field))}" for field in ("passed", "failed", "errors", "skipped", "assertions")),
                  "Notes: " + str(run.get("notes", "")), ""]
    lines += ["INITIAL FAILURES", bullets(summary.get("initial_failures", [])), "", "CORRECTIONS", bullets(summary.get("corrections", [])), "",
              "ACTUALLY RECORDED VISUAL/MANUAL CHECKS", bullets(summary.get("visual_checks", [])), ""]
    for name, result in sorted(junit.items()):
        lines += ["JUNIT: " + name, "; ".join(f"{key}: {result[key]}" for key in ("passed", "failed", "error", "skipped", "assertions"))]
        lines += [f"  {item['status'].upper()}: {item['name']} | assertions={display(item['assertions'])}; seconds={display(item['seconds'])}" for item in result["tests"]]
        lines.append("")
    lines += ["RETAINED EVIDENCE MANIFEST (original files are not repackaged)"]
    lines += [f"{name} | {item['bytes']} bytes | SHA256 {item['sha256']}" for name, item in sorted(evidence.items())]
    lines += ["", "MYSQL VALIDATION", summary["mysql_validation"], "", "LIMITATIONS", bullets(summary.get("limitations", [])), ""]
    return "\n".join(lines)


def report(summary: dict, changed: dict[str, str], sources: dict[str, bytes], status: str, head: str, stamp: str) -> str:
    lines = ["# Case lifecycle and follow-up tracking — final review", "", f"Generated {stamp}. Branch `{BRANCH}`; HEAD `{head}`; baseline `{BASELINE}` (`{BASELINE_COMMIT}`).", "",
             "## Executive summary", "", summary["executive_summary"], "", "## FR compliance", "",
             "| Requirement | Assessment | Evidence and result |", "|---|---|---|"]
    for key in (f"FR-2.{index}" for index in range(1, 6)):
        item = summary["requirements"][key]
        detail = item["assessment"] + " " + ", ".join(f"`{name}`" for name in item.get("evidence", []))
        lines.append(f"| {key} | {item['status']} | {cell(detail)} |")
    lines += ["", "## Architecture and database changes", "",
              "The existing report submission, verification, lifecycle, policy and evidence services remain the integration points. Both online and offline report submission initialize Received. A separate nullable case_stage and version counter preserve the eight existing report workflow states; historical progress is projected without backfilling fictional events.", "",
              "The additive report_follow_ups child table stores immutable text, submission time and a retry identity scoped uniquely to report and citizen. Writes share the parent report row lock with stage transitions. Identical retries return the saved receipt; new work is rejected for terminal cases. Follow-ups keep the original case reference and do not create independent reports, publication or AI jobs.", "",
              "Stage audits reuse AdminAuditEvent. Citizen-visible explanations and confidential reviewer notes are held separately. The tracking service returns explicit citizen/admin projections; the citizen page never renders private audit notes. The progress presenter uses recorded timeline entries rather than assuming every earlier stage occurred.", "",
              "## Routes and permissions", "",
              "| Method and route | Access and purpose |", "|---|---|",
              "| GET /reports/{uuid}/case | Authenticated owning citizen; HTML tracking page |",
              "| GET /reports/{uuid}/tracking | Authenticated owning citizen; explicit private JSON projection |",
              "| POST /reports/{uuid}/follow-ups | Owning citizen, CSRF and text validation; linked follow-up |",
              "| GET /admin/reports/{uuid} | Existing administrator review page with case controls |",
              "| GET /admin/reports/{uuid}/tracking | Administrator-only tracking projection |",
              "| POST /admin/reports/{uuid}/case-stage | Administrator, CSRF, allowed transition and current revision |", "",
              "UUID routes and policies authorize access; reference numbers are display identifiers. Private case responses are excluded from service-worker caching.", "",
              "## Citizen and administrator interface", "",
              "Dashboard, My Reports and existing report details expose Track Case for submitted reports. The case page presents the original reference/title, stage and review state, dates, real-history progress, public timeline, text-only additional information and the authorized Evidence Vault link. Existing offline controls are retained.", "",
              "The existing administrator report page provides permitted next-stage choices, a mandatory public explanation, separately labeled confidential notes, confirmation, complete authorized history and linked citizen information. Case progress, verification, duplicate review and public publication remain separate controls.", "",
              "JavaScript prevents duplicate clicks, preserves text and retry identity on uncertain responses and shows success only after a saved server receipt. Server-rendered form responses support validation recovery without JavaScript. English/Bangla labels and messages reuse the locale switch; citizen submissions and administrator-written explanations are displayed as escaped original content. Dates use Bangladesh time and localized digits. New actions provide readable mobile layouts, keyboard focus and large touch targets.", "",
              "## Executed tests and checks", "", "Full and targeted runs are listed separately; these rows are not additive unique-test totals.", "",
              "| Run | Type | Exit | Passed / failed / errors / skipped | Assertions | Seconds |", "|---|---|---|---|---|---|"]
    for run in summary["runs"]:
        counts = " / ".join(display(run.get(key)) for key in ("passed", "failed", "errors", "skipped"))
        lines.append("| " + " | ".join(cell(value) for value in (run["label"], run["suite_type"], run["exit_code"], counts, display(run.get("assertions")), display(run.get("duration_seconds")))) + " |")
    lines += ["", "Exact commands, run notes, JUnit test names and evidence hashes are retained in CASE_LIFECYCLE_TEST_RESULTS.txt.", "",
              "## Initial failures and corrections", "", bullets(summary.get("initial_failures", [])), "", bullets(summary.get("corrections", [])), "",
              "## Visual checks actually performed", "", bullets(summary.get("visual_checks", [])), "",
              "## Known limitations and remaining risks", "", bullets(summary.get("limitations", [])), "", bullets(summary.get("remaining_risks", [])), "", summary["mysql_validation"], "",
              "Follow-up attachments are not supported. The original report-bound Evidence Vault remains the supported evidence workflow; no follow-up upload control is presented.", "",
              "## Migration requirements", "", summary["migration_status"], "",
              "Required additive migrations are database/migrations/2026_12_15_000100_add_case_stage_to_reports_table.php and database/migrations/2026_12_15_000200_create_report_follow_ups_table.php. Apply only through ordinary forward migrations after the separately required approval and normal backup procedure. Do not reset existing tables or regenerate established keys.", "",
              "## Independent manual testing", "", bullets(summary.get("manual_testing", []), "Use the current checkpoint's manual procedure; no independent manual sign-off is claimed."), "",
              "## Changed and new source against baseline", "", "| State against baseline | Path |", "|---|---|"]
    lines += [f"| {cell(state)} | `{name}` |" for name, state in sorted(changed.items())]
    lines += ["", "## Git status", "", "Read-only current status for selected source paths. Environment/runtime/generated/vendor files are intentionally outside this sanitized inventory.", "", fence(status), "",
              "## Source and sanitization scope", "",
              f"The updated-source document includes {len(sources)} complete selected files with original-byte SHA256 hashes. Changed tracked files are compared against {BASELINE}; nonignored untracked source is included with full new-file patches. Unchanged dependencies are labeled context-only and are not counted as new feature changes.", "",
              "Environment contents, actual local secret values, private keys, stored reports/evidence/databases, runtime directories, raw runner logs, dependencies and generated builds are excluded. Selected files, metadata and final outputs are checked for local environment secret values and token/private-key signatures. Symlinks, Windows reparse points and escaping paths are rejected. The exporter performs read-only Git inspections and only replaces the four named review documents."]
    for name in sorted(sources):
        if name in DOCS or name.startswith("docs/case-lifecycle-follow-up/") and "MYSQL" in PurePosixPath(name).stem.upper():
            lines += ["", "## Retained checkpoint: " + name, "", fence(sources[name].decode("utf-8"), "markdown")]
    lines.append("")
    return "\n".join(lines)


def source_document(sources: dict[str, bytes], changed: dict[str, str], head: str) -> str:
    lines = ["# Case lifecycle — complete selected source", "", f"Branch `{BRANCH}`; HEAD `{head}`; baseline `{BASELINE_COMMIT}`.",
             "Original-byte hashes below cover each complete file, including original encoding/newline bytes. Source is displayed as UTF-8. Deleted files appear in the full diff; context-only files are unchanged dependencies.", "",
             "| Path | Selection | Bytes | SHA256 |", "|---|---|---|---|"]
    for name, data in sorted(sources.items()):
        lines.append(f"| `{name}` | {changed.get(name, 'unchanged context only')} | {len(data)} | {hashlib.sha256(data).hexdigest()} |")
    for name, data in sorted(sources.items()):
        language = {".php": "php", ".js": "javascript", ".mjs": "javascript", ".py": "python", ".md": "markdown", ".json": "json", ".css": "css", ".xml": "xml"}.get(PurePosixPath(name).suffix, "text")
        lines += ["", "## " + name, "", fence(data.decode("utf-8"), language)]
    lines.append("")
    return "\n".join(lines)


def generate() -> list[str]:
    if git("branch", "--show-current").decode().strip() != BRANCH:
        raise ExportError("The active branch is not the authorized feature branch.")
    if git("rev-parse", "--verify", f"{BASELINE}^{{commit}}").decode().strip() != BASELINE_COMMIT:
        raise ExportError("The expected baseline commit did not match.")
    git("merge-base", "--is-ancestor", BASELINE_COMMIT, "HEAD")
    head = git("rev-parse", "HEAD").decode().strip()
    secrets = environment_secrets()
    summary, junit, evidence = load_summary(secrets)
    changed, sources, patch, status = selection(secrets)
    if DOCS[0] not in sources:
        raise ExportError("The final progress checkpoint is missing from selected source.")
    stamp = datetime.now(timezone(timedelta(hours=6))).isoformat(timespec="seconds")
    payloads = (
        report(summary, changed, sources, status, head, stamp).encode("utf-8"),
        source_document(sources, changed, head).encode("utf-8"),
        patch,
        test_results(summary, junit, evidence).encode("utf-8"),
    )
    for payload in payloads:
        inspect(payload, secrets)
    # Confirm every captured source is still identical before publishing.
    if git("rev-parse", "HEAD").decode().strip() != head or git("branch", "--show-current").decode().strip() != BRANCH:
        raise ExportError("Git identity changed during export; retry after edits stop.")
    for name, data in sources.items():
        if checked_path(name).read_bytes() != data:
            raise ExportError("Source changed during export; retry after edits stop.")
    review = checked_path("review", missing=True, directory=True)
    review.mkdir(exist_ok=True)
    destinations = [checked_path("review/" + name, missing=True) for name in OUTPUTS]
    temporary = []
    try:
        for payload in payloads:
            with tempfile.NamedTemporaryFile(prefix=".case-review-", suffix=".tmp", dir=review, delete=False) as stream:
                temporary.append(Path(stream.name))
                stream.write(payload)
                stream.flush()
                os.fsync(stream.fileno())
        for staged, destination in zip(temporary, destinations):
            os.replace(staged, destination)
        return ["review/" + name for name in OUTPUTS]
    finally:
        for path in temporary:
            if path.exists():
                path.unlink()


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--generate", action="store_true", help="Generate only after final verified summary metadata is present; replace only the four fixed review documents.")
    args = parser.parse_args()
    if not args.generate:
        parser.error("Pass --generate only after final verification and finalized summary metadata.")
    try:
        names = generate()
    except ExportError as error:
        print("Review export stopped: " + str(error), file=sys.stderr)
        return 1
    except (OSError, UnicodeError, ValueError, TypeError, KeyError, ET.ParseError):
        # Never serialize an exception: decoder/Git/XML errors can contain rejected data.
        print("Review export stopped: final metadata, source, evidence, or path/secret safety validation failed. No rejected contents are printed.", file=sys.stderr)
        return 1
    print("Generated sanitized review documents:")
    for name in names:
        print(name)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
