"""Create sanitized review artifacts for the Admin Verification / Impact Stories work.

Usage (from the project root):
    python scripts/export-admin-impact-review.py <base-commit-or-branch>

Writes review/ADMIN_IMPACT_GIT_DIFF.txt and review/ADMIN_IMPACT_UPDATED_SOURCE.txt.
Secret-like files (.env, keys, databases, sessions, vault/storage) are always skipped,
and any line that looks like a credential assignment is masked.
"""
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
BASE = sys.argv[1] if len(sys.argv) > 1 else "origin/feature/analytics-bribe-gemini"
SKIP = re.compile(r"(^|/)(\.env($|\.)(?!example)|.*\.(sqlite|db|key|pem|p12)$|storage/|vendor/|node_modules/|review/)")
SECRET = re.compile(r"(?i)((api[_-]?key|secret|password|token)\s*[=:]\s*)(['\"]?)([^'\"\s]{12,})")


def git(*args: str) -> str:
    return subprocess.run(["git", *args], cwd=ROOT, check=True, capture_output=True, text=True, encoding="utf-8").stdout


def mask(text: str) -> str:
    return SECRET.sub(lambda m: m.group(1) + m.group(3) + "***MASKED***", text)


files = [f for f in git("diff", "--name-only", BASE, "--", ".").splitlines() if not SKIP.search(f)]
(ROOT / "review").mkdir(exist_ok=True)
(ROOT / "review/ADMIN_IMPACT_GIT_DIFF.txt").write_text(
    mask(git("diff", "--stat", BASE, "--", *files) + "\n" + git("diff", BASE, "--", *files)), encoding="utf-8")

parts = []
for name in files:
    path = ROOT / name
    if path.is_file():
        parts.append(f"===== {name} =====\n{mask(path.read_text(encoding='utf-8', errors='replace'))}\n")
(ROOT / "review/ADMIN_IMPACT_UPDATED_SOURCE.txt").write_text("".join(parts), encoding="utf-8")
print(f"Wrote review artifacts for {len(files)} files.")
