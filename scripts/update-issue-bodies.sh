#!/bin/bash
# ============================================================
#  update-issue-bodies.sh — write the defect descriptions into GitHub issues #1-#13
#  Bodies: docs/defects/issues/issue-<n>-<D-id>.md (regenerate with make_issue_bodies.py)
#
#  Needs the GitHub CLI logged in as you:
#      winget install --id GitHub.cli      (once)
#      gh auth login                       (once, choose GitHub.com -> HTTPS -> browser)
#  Usage:  bash scripts/update-issue-bodies.sh          (dry run: shows what would change)
#          bash scripts/update-issue-bodies.sh --apply  (edits the issues)
# ============================================================
set -e
REPO=hussainali-code/SQE-Dolibarr-Testing
DIR="$(cd "$(dirname "$0")/.." && pwd)/docs/defects/issues"

command -v gh >/dev/null || { echo "GitHub CLI (gh) not found: winget install --id GitHub.cli"; exit 1; }
gh auth status >/dev/null 2>&1 || { echo "Not logged in: run  gh auth login"; exit 1; }

for f in "$DIR"/issue-*.md; do
  n=$(basename "$f" | sed -E 's/issue-0*([0-9]+)-.*/\1/')
  title=$(gh issue view "$n" --repo "$REPO" --json title -q .title)
  if [ "$1" = "--apply" ]; then
    gh issue edit "$n" --repo "$REPO" --body-file "$f" >/dev/null
    echo "updated #$n  $title"
  else
    echo "would update #$n  $title  <-  $(basename "$f")"
  fi
done
[ "$1" = "--apply" ] || echo "Dry run only. Re-run with --apply to write the bodies."
