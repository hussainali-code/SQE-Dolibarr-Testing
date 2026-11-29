#!/usr/bin/env python3
"""
Builds Project_24I-3029_24I-3073_B.zip — the whole repository INCLUDING .git (brief §6:
"Include the .git folder in the zip so the commit history is kept").

Left out: secrets (.env), installed dependencies (node_modules, vendor), generated output
(build/, test-results/, caches) and the downloaded upstream source (dolibarr-src/), which
can be re-created with the scripts in the repo.

Run it on an up-to-date main after the last merge:   python scripts/report/build_zip.py
"""
import subprocess
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
NAME = "Project_24I-3029_24I-3073_B"
OUT = ROOT / "build" / f"{NAME}.zip"
SKIP_DIRS = {"node_modules", "vendor", "build", "test-results", "__pycache__", ".pytest_cache",
             "dolibarr-src", ".phpunit.cache", ".idea", ".vscode", ".scannerwork"}
SKIP_FILES = {".env", ".DS_Store"}


def main():
    status = subprocess.run(["git", "status", "--porcelain"], cwd=ROOT, capture_output=True, text=True).stdout
    if status.strip():
        print("Warning: uncommitted changes are included in the zip but not in .git history:\n" + status)
    branch = subprocess.run(["git", "branch", "--show-current"], cwd=ROOT, capture_output=True, text=True).stdout.strip()
    print(f"Branch: {branch}")

    # files tracked by git are always included, even inside a skipped folder (e.g. build/logs/.gitkeep)
    tracked = set(subprocess.run(["git", "ls-files"], cwd=ROOT, capture_output=True, text=True).stdout.splitlines())

    OUT.parent.mkdir(parents=True, exist_ok=True)
    count = 0
    with zipfile.ZipFile(OUT, "w", zipfile.ZIP_DEFLATED) as z:
        for path in sorted(ROOT.rglob("*")):
            rel = path.relative_to(ROOT)
            parts = rel.parts
            if rel.as_posix() not in tracked and (
                    any(p in SKIP_DIRS for p in parts[:-1]) or (path.is_dir() and path.name in SKIP_DIRS)):
                continue
            if path.is_dir():
                # keep empty directories: git needs .git/refs/heads etc. even when they are empty
                if not any(path.iterdir()):
                    z.write(path, Path(NAME) / rel)
                continue
            if path.name in SKIP_FILES:
                continue
            z.write(path, Path(NAME) / rel)
            count += 1
    has_git = any(n.startswith(f"{NAME}/.git/") for n in zipfile.ZipFile(OUT).namelist())
    print(f"{OUT} — {count} files, {OUT.stat().st_size / 1e6:.1f} MB, .git included: {has_git}")
    if not has_git:
        sys.exit("ERROR: .git missing from the zip")


if __name__ == "__main__":
    main()
