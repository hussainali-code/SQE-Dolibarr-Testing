#!/bin/bash
# ============================================================
#  setup.sh — One-time configuration after a fresh start/reset
#  Enables Products + Stocks + API modules, disables negative
#  stock, creates API keys for admin and the "operator" role,
#  and writes the keys into .env.
#  Usage: bash scripts/setup.sh      (then: bash scripts/seed.sh)
# ============================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
ENV_FILE="$PROJECT_ROOT/.env"
CONTAINER=sqe_dolibarr_web

[ -f "$ENV_FILE" ] || cp "$PROJECT_ROOT/.env.example" "$ENV_FILE"

# Write or replace KEY=VALUE in .env (portable: no "sed -i" differences between GNU/BSD)
set_env() {
    local key="$1" value="$2" tmp
    tmp="$(mktemp)"
    grep -v "^${key}=" "$ENV_FILE" > "$tmp" || true
    echo "${key}=${value}" >> "$tmp"
    mv "$tmp" "$ENV_FILE"
}

echo "[1/2] Running Dolibarr configuration inside $CONTAINER ..."
# The PHP script is streamed through stdin, which works the same on Linux, macOS and Git-Bash.
OUTPUT=$(docker exec -i "$CONTAINER" php < "$SCRIPT_DIR/setup-dolibarr.php")
echo "$OUTPUT" | grep -v '^ENV:'

echo "[2/2] Saving API keys to .env ..."
echo "$OUTPUT" | grep '^ENV:' | sed 's/^ENV://' | tr -d '\r' | while IFS='=' read -r key value; do
    set_env "$key" "$value"
    echo "  $key saved"
done

echo ""
echo "Done. Next: bash scripts/seed.sh"
