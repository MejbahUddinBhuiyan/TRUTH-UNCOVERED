"""Build the sanitized source review ZIP using only Git-listed allowlisted files.

Run from any directory with ``python scripts/export-simplified-review.py`` after
documentation and testing are complete. This never stages, commits, or changes
application source. It writes only the fixed ignored review ZIP and checksum.
"""

from __future__ import annotations

import difflib
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import sys
import tempfile
import zipfile


ROOT = Path(__file__).resolve().parents[1]
BASELINE = "module-2"
BRANCH = "feature/simplified-offline-reporting"
ARCHIVE = "truth-uncovered-simplified-offline-review.zip"
ROOT_NAMES = {
    ".editorconfig", ".env.example", ".gitattributes", ".gitignore", "LICENSE",
    "README.md", "artisan", "composer.json", "composer.lock", "package.json",
    "package-lock.json", "phpunit.xml", "playwright.config.js", "vite.config.js",
}
SOURCE_ROOTS = {
    "app", "bootstrap", "config", "database", "docs", "lang", "public",
    "resources", "routes", "scripts", "tests",
}
EXTENSIONS = {
    ".php", ".js", ".mjs", ".css", ".html", ".json", ".jsonl", ".md",
    ".py", ".xml", ".ini", ".toml", ".txt", ".yml", ".yaml", ".cnf",
    ".webmanifest", ".ps1",
}
PUBLIC_IMAGES = {
    "public/favicon.ico", "public/icons/icon-192.png", "public/icons/icon-512.png",
}
AI_ROOT_NAMES = {"README.md", "requirements.txt", "requirements-dev.txt", "pytest.ini", "ruff.toml"}
AI_SOURCE_ROOTS = {"app", "tests", "scripts"}
# Manually reviewed templates: blank/null application secrets and explicitly
# fictional defaults; the AI API key is exactly its change-me placeholder.
# Fail closed if either template changes, including an accidental secret edit.
TEMPLATE_SHA256 = {
    ".env.example": "78b94e06787600cf9de5c37b18bb7176f6a57ca9b68cd026d9512a47420be206",
    "ai-service/.env.example": "3d7eb9c2f10fdf2254ced94d61c8c0914081ad5450c9cea98e9df0046bfa03cc",
}
FORBIDDEN_COMPONENTS = {
    ".git", ".aws", ".codex", ".agents", ".venv", "venv", "vendor",
    "node_modules", "storage", "review", "reviews", "__pycache__", ".cache",
    "model_cache", "model-cache", ".pytest_cache", ".mypy_cache",
    ".ruff_cache", ".phpunit.cache", "test-results", "playwright-report",
    "browser-profile", "browser-profiles", "sessions", "logs", "uploads",
}
FORBIDDEN_NAMES = {
    "localadminseeder.php", "auth.json", "credentials", "credentials.json",
    "id_rsa", "id_ed25519", ".npmrc", ".pypirc", "public/hot",
}
REVIEW_NAMES = {
    "_review/source-files.json", "_review/changed-files.json",
    "_review/changes.patch", "_review/archive-verification.json",
}
REQUIRED_DOCS = {
    f"docs/simplified-offline-reporting/{name}.md"
    for name in ("README", "ARCHITECTURE", "CHANGELOG", "SECURITY_REVIEW", "MANUAL_TESTING", "TEST_REPORT")
}
SECRET_KEY = re.compile(r"PASSWORD|SECRET|TOKEN|(?:^|_)KEY(?:_|$)|CREDENTIAL", re.I)
ENV_LINE = re.compile(r"^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)\s*=\s*(.*?)\s*$")
SECRET_PATTERNS = (
    re.compile(rb"-----BEGIN (?:RSA |EC |OPENSSH |ENCRYPTED )?PRIVATE KEY-----\r?\n[A-Za-z0-9+/]{20}"),
    re.compile(rb"\b(?:AKIA|ASIA)[A-Z0-9]{16}\b"),
    re.compile(rb"\bgh[pousr]_[A-Za-z0-9]{30,}\b"),
)


class ExportError(Exception):
    """Messages deliberately never contain source content or secret values."""


def git(*args: str, accepted: tuple[int, ...] = (0,)) -> bytes:
    result = subprocess.run(
        ["git", "-c", "core.quotePath=false", *args], cwd=ROOT,
        stdout=subprocess.PIPE, stderr=subprocess.PIPE, check=False,
    )
    if result.returncode not in accepted:
        raise ExportError("A required Git inspection failed; no source archive was published.")
    return result.stdout


def git_names(*args: str) -> set[str]:
    return {name.decode("utf-8") for name in git(*args).split(b"\0") if name}


def sha256(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def clean_name(name: str) -> bool:
    path = PurePosixPath(name)
    return bool(name) and not path.is_absolute() and "\\" not in name and ":" not in name and all(
        part not in {"", ".", ".."} for part in path.parts
    ) and path.as_posix() == name


def forbidden(name: str) -> bool:
    if not clean_name(name):
        return True
    if name in TEMPLATE_SHA256:
        return False
    lower = name.casefold()
    parts = PurePosixPath(lower).parts
    if any(part in FORBIDDEN_COMPONENTS for part in parts):
        return True
    if parts[-1] in FORBIDDEN_NAMES or lower in FORBIDDEN_NAMES:
        return True
    if parts[-1].startswith((".env", "credentials.", ".npmrc", ".pypirc")):
        return True
    if lower.startswith(("public/build/", "public/storage/", "bootstrap/cache/", "ai-service/models/")):
        return True
    return any(part.startswith(".") for part in parts[1:] if part != ".htaccess")


def allowed(name: str) -> bool:
    if forbidden(name):
        return False
    if name in ROOT_NAMES or name in TEMPLATE_SHA256 or name in PUBLIC_IMAGES or name == "public/.htaccess":
        return True
    path = PurePosixPath(name)
    if path.parts[0] == "ai-service":
        if len(path.parts) == 2:
            return path.name in AI_ROOT_NAMES
        # The sole packaged dataset is the tracked fictional evaluation fixture.
        if name == "ai-service/data/eval_pairs.jsonl":
            return True
        return path.parts[1] in AI_SOURCE_ROOTS and path.suffix.casefold() in EXTENSIONS
    return path.parts[0] in SOURCE_ROOTS and path.suffix.casefold() in EXTENSIONS


def safe_path(name: str, *, missing: bool = False) -> Path:
    if not clean_name(name):
        raise ExportError("An unsafe source path was rejected.")
    path = ROOT / name
    current = ROOT
    for part in PurePosixPath(name).parts:
        current /= part
        if not current.exists() and not current.is_symlink():
            if missing:
                break
            raise ExportError("An expected source path is missing.")
        item = current.lstat()
        if stat.S_ISLNK(item.st_mode) or getattr(item, "st_file_attributes", 0) & getattr(stat, "FILE_ATTRIBUTE_REPARSE_POINT", 0):
            raise ExportError("A selected path uses a symbolic link or Windows reparse point.")
    try:
        path.resolve().relative_to(ROOT)
    except ValueError as error:
        raise ExportError("A selected path resolves outside the workspace.") from error
    if not missing and not path.is_file():
        raise ExportError("A selected source entry is not a regular file.")
    return path


def local_secret_values() -> set[bytes]:
    """Read private environment values only in memory; never package or print them."""
    values: set[bytes] = set()
    for directory in (ROOT, ROOT / "ai-service"):
        for path in directory.glob(".env*"):
            if path.name == ".env.example" or not path.is_file() or path.is_symlink():
                continue
            for line in path.read_text(encoding="utf-8-sig").splitlines():
                match = ENV_LINE.match(line)
                if not match or not SECRET_KEY.search(match[1]):
                    continue
                value = match[2].strip()
                if len(value) >= 2 and value[0] in "\"'" and value[-1] == value[0]:
                    value = value[1:-1]
                else:
                    value = re.split(r"\s+#", value, maxsplit=1)[0]
                if len(value) >= 12 and not value.startswith(("${", "change-me", "your-")):
                    values.add(value.encode("utf-8"))
                    if value.startswith("base64:"):
                        values.add(value[7:].encode("utf-8"))
    return values


def inspect_content(data: bytes, secrets: set[bytes]) -> None:
    if any(secret in data for secret in secrets) or any(pattern.search(data) for pattern in SECRET_PATTERNS):
        raise ExportError("A selected source or patch matched a secret/private-key check; export stopped without disclosing it.")


def json_bytes(value: object) -> bytes:
    return (json.dumps(value, ensure_ascii=False, indent=2) + "\n").encode("utf-8")


def new_file_patch(name: str, data: bytes) -> bytes:
    prefix = f"diff --git a/{name} b/{name}\nnew file mode 100644\n"
    try:
        content = data.decode("utf-8").replace("\r\n", "\n")
    except UnicodeDecodeError:
        # Git supplies a complete binary literal patch; no source file is changed.
        raw = git("diff", "--no-index", "--binary", "--no-ext-diff", "--", "/dev/null", name, accepted=(1,))
        lines = raw.splitlines(keepends=True)
        if not lines or b"GIT binary patch\n" not in lines:
            raise ExportError("A new binary source file could not be safely represented in the review patch.")
        lines[0] = f"diff --git a/{name} b/{name}\n".encode("utf-8")
        return b"".join(lines)
    if not content:
        return (prefix + "index 0000000..e69de29\n").encode("utf-8")
    patch = prefix + "".join(difflib.unified_diff(
        [], content.splitlines(keepends=True), fromfile="/dev/null", tofile=f"b/{name}",
    ))
    if not patch.endswith("\n"):
        patch += "\n\\ No newline at end of file\n"
    return patch.encode("utf-8")


def build_entries() -> tuple[dict[str, bytes], int]:
    if git("branch", "--show-current").decode().strip() != BRANCH:
        raise ExportError("The active branch is not the authorized feature branch.")
    baseline_commit = git("rev-parse", "--verify", f"{BASELINE}^{{commit}}").decode().strip()
    tracked = git_names("ls-files", "--cached", "-z")
    untracked = git_names("ls-files", "--others", "--exclude-standard", "-z")
    sources: dict[str, bytes] = {}
    secrets = local_secret_values()
    for name in sorted(tracked | untracked):
        if not allowed(name):
            continue
        path = safe_path(name, missing=True)
        if not path.exists():
            continue  # Deleted tracked files are represented in the patch below.
        path = safe_path(name)
        data = path.read_bytes()
        if name in TEMPLATE_SHA256 and sha256(data) != TEMPLATE_SHA256[name]:
            raise ExportError("An environment example changed after its placeholder-only review; inspect it before export.")
        inspect_content(data, secrets)
        sources[name] = data
    if not TEMPLATE_SHA256.keys() <= sources.keys():
        raise ExportError("A verified configuration example is missing from the source package.")
    if not REQUIRED_DOCS <= sources.keys():
        raise ExportError("Complete the six required review documents before exporting.")
    case_names = [name.casefold() for name in sources]
    if len(case_names) != len(set(case_names)):
        raise ExportError("The source list contains duplicate case-insensitive paths.")

    changed_raw = git("diff", "--name-status", "--no-renames", "-z", BASELINE, "--").split(b"\0")
    changed = []
    diff_paths = []
    for index in range(0, len(changed_raw) - 1, 2):
        state, name = changed_raw[index].decode(), changed_raw[index + 1].decode("utf-8")
        if allowed(name) and (name in sources or state == "D"):
            safe_path(name, missing=state == "D")
            changed.append({"status": state, "path": name})
            diff_paths.append(name)
    patch_parts = []
    # Bound command-line length on Windows while keeping every diff path explicit.
    batch: list[str] = []
    length = 0
    for name in sorted(diff_paths):
        if batch and length + len(name) > 6000:
            patch_parts.append(git("diff", "--binary", "--no-ext-diff", "--no-textconv", "--no-renames", BASELINE, "--", *batch))
            batch, length = [], 0
        batch.append(name)
        length += len(name) + 3
    if batch:
        patch_parts.append(git("diff", "--binary", "--no-ext-diff", "--no-textconv", "--no-renames", BASELINE, "--", *batch))
    for name in sorted(untracked & sources.keys()):
        changed.append({"status": "A (untracked)", "path": name})
        patch_parts.append(new_file_patch(name, sources[name]))
    patch = b"".join(patch_parts)
    inspect_content(patch, secrets)
    # Do not publish an archive assembled while the working tree was changing.
    if any(safe_path(name).read_bytes() != data for name, data in sources.items()):
        raise ExportError("Selected source changed during export; rerun after edits finish.")
    source_manifest = [{"path": name, "bytes": len(data), "sha256": sha256(data)} for name, data in sorted(sources.items())]
    for item in changed:
        if item["path"] in sources:
            data = sources[item["path"]]
            item.update({"bytes": len(data), "sha256": sha256(data)})
    entries = dict(sources)
    entries["_review/source-files.json"] = json_bytes({"files": source_manifest, "scope": "Current included source bytes; generated _review files excluded from this self-manifest."})
    entries["_review/changed-files.json"] = json_bytes({"branch": BRANCH, "baseline": BASELINE, "baseline_commit": baseline_commit, "files": sorted(changed, key=lambda item: item["path"])})
    entries["_review/changes.patch"] = patch
    entries["_review/archive-verification.json"] = json_bytes({
        "source_files": len(sources), "archive_members": len(sources) + len(REVIEW_NAMES),
        "selection": "Git cached and untracked nonignored paths filtered by explicit roots, extensions, exact template hashes and exact public image names.",
        "checks": ["safe relative paths", "no symlinks/reparse points/outside-root paths", "no case-insensitive duplicates", "placeholder-only example hashes verified", "private local secret and key patterns checked in memory", "all ZIP member names/bytes rechecked after writing", "ZIP CRC test"],
        "excluded": [".env and environment backups", "private credentials and LocalAdminSeeder.php", ".git and local settings", "storage/runtime uploads/evidence/NID/session/database/log data", "vendor/node_modules/virtualenv/model caches and weights", "public/build/public/hot/public/storage", "archives and previous review output", "unlisted files and binary fixtures outside the exact public icon allowlist"],
        "templates": TEMPLATE_SHA256,
        "test_results": "See docs/simplified-offline-reporting/TEST_REPORT.md; this export does not run tests.",
    })
    return entries, len(sources)


def verify_archive(path: Path, entries: dict[str, bytes]) -> None:
    with zipfile.ZipFile(path) as archive:
        names = archive.namelist()
        if len(names) != len(set(name.casefold() for name in names)) or set(names) != entries.keys():
            raise ExportError("ZIP member enumeration did not match the reviewed manifest.")
        for info in archive.infolist():
            name = info.filename
            if not clean_name(name) or (name not in REVIEW_NAMES and not allowed(name)):
                raise ExportError("An unsafe or excluded ZIP member was detected.")
            if stat.S_ISLNK(info.external_attr >> 16) or archive.read(name) != entries[name]:
                raise ExportError("A ZIP member failed its source-byte or link validation.")
        if archive.testzip() is not None:
            raise ExportError("ZIP CRC verification failed.")


def main() -> None:
    entries, source_count = build_entries()
    destination = safe_path(f"review/{ARCHIVE}", missing=True)
    if subprocess.run(["git", "check-ignore", "-q", "--", f"review/{ARCHIVE}"], cwd=ROOT, check=False).returncode != 0:
        raise ExportError("The output archive is not Git-ignored.")
    destination.parent.mkdir(parents=True, exist_ok=True)
    safe_path(f"review/{ARCHIVE}", missing=True)
    temporary = None
    try:
        with tempfile.NamedTemporaryFile(prefix="simplified-review-", suffix=".tmp", dir=destination.parent, delete=False) as handle:
            temporary = Path(handle.name)
        with zipfile.ZipFile(temporary, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
            for name, data in sorted(entries.items()):
                info = zipfile.ZipInfo(name)
                info.compress_type = zipfile.ZIP_DEFLATED
                info.external_attr = (stat.S_IFREG | 0o644) << 16
                archive.writestr(info, data)
        verify_archive(temporary, entries)
        temporary.replace(destination)
        temporary = None
        checksum = sha256(destination.read_bytes())
        checksum_path = safe_path(f"review/{ARCHIVE}.sha256", missing=True)
        checksum_path.write_text(f"{checksum}  {ARCHIVE}\n", encoding="ascii")
        print(json.dumps({"source_files": source_count, "path": str(destination), "size_bytes": destination.stat().st_size, "sha256": checksum}))
    finally:
        if temporary is not None:
            temporary.unlink(missing_ok=True)


if __name__ == "__main__":
    try:
        main()
    except (ExportError, UnicodeError, OSError, zipfile.BadZipFile) as error:
        # Do not emit exception values from OS/Git/source parsers that may include
        # credentials, source lines, or private paths.
        message = str(error) if isinstance(error, ExportError) else "Source export failed a filesystem, text, or archive check."
        print(message, file=sys.stderr)
        sys.exit(1)
