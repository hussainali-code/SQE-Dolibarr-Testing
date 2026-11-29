#!/usr/bin/env bash
# ============================================================
#  get-dolibarr-src.sh — fetch the EXACT baseline of the system under test
#  Upstream : https://github.com/Dolibarr/dolibarr  (GPL-3.0-or-later)
#  Tag      : 20.0.0
#  Commit   : 697bf01970740a3339cd99cf055b4428fc5e051c
#  Same version as the Docker image dolibarr/dolibarr:20.0.0 used by docker-compose.yml
#  Usage    : bash scripts/get-dolibarr-src.sh
# ============================================================
set -euo pipefail

TAG="20.0.0"
COMMIT="697bf01970740a3339cd99cf055b4428fc5e051c"
DEST="$(cd "$(dirname "$0")/.." && pwd)/dolibarr-src"

if [ ! -d "$DEST/.git" ]; then
    git clone --depth 1 --branch "$TAG" https://github.com/Dolibarr/dolibarr.git "$DEST"
fi

ACTUAL="$(git -C "$DEST" rev-parse HEAD)"
if [ "$ACTUAL" != "$COMMIT" ]; then
    echo "ERROR: dolibarr-src is at $ACTUAL but the baseline is $COMMIT" >&2
    exit 1
fi
echo "dolibarr-src OK at baseline $COMMIT (tag $TAG)"

# ------------------------------------------------------------
#  Local fixes on top of the baseline (patches/*.patch), e.g. D-01.
#  Idempotent: a patch that is already applied is skipped. Set SQE_NO_PATCHES=1 for the pure baseline.
#  Note: only the white-box gates (unit, mutation, Sonar) use dolibarr-src; the API/E2E tests run the unpatched
#  Docker image dolibarr/dolibarr:20.0.0, so their D-01 tests still show the upstream behaviour.
# ------------------------------------------------------------
PATCH_DIR="$(cd "$(dirname "$0")/.." && pwd)/patches"
if [ "${SQE_NO_PATCHES:-0}" != "1" ] && compgen -G "$PATCH_DIR/*.patch" > /dev/null; then
    for p in "$PATCH_DIR"/*.patch; do
        if git -C "$DEST" apply --reverse --check "$p" 2>/dev/null; then
            echo "patch already applied: $(basename "$p")"
        else
            git -C "$DEST" apply "$p"
            echo "patch applied: $(basename "$p")"
        fi
    done
fi
