#!/bin/bash
# ============================================================
#  reset.sh — Wipe all Docker volumes and restart fresh
#  Use between test runs to restore a clean database state
#  Usage: bash scripts/reset.sh
# ============================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"

echo ""
echo "=================================================="
echo "  SQE Dolibarr — Full Environment Reset"
echo "=================================================="
echo ""

cd "$PROJECT_ROOT"

echo "[1/4] Stopping and removing containers + volumes..."
docker compose down -v --remove-orphans

echo ""
echo "[2/4] Pulling latest images (if needed)..."
docker compose pull --quiet

echo ""
echo "[3/4] Starting fresh containers..."
docker compose up -d dolibarr_db dolibarr_web

echo ""
echo "[4/4] Waiting for Dolibarr to be ready..."
echo "      (This can take up to 90 seconds on first start)"

READY=false
for i in $(seq 1 30); do
    STATUS=$(curl -s -o /dev/null -w "%{http_code}" http://localhost:8080/index.php 2>/dev/null || echo "000")
    if [ "$STATUS" = "200" ] || [ "$STATUS" = "302" ]; then
        READY=true
        break
    fi
    echo "      Attempt $i/30 — HTTP $STATUS — waiting..."
    sleep 5
done

echo ""
if [ "$READY" = "true" ]; then
    echo "✅  Dolibarr is ready at http://localhost:8080"
    echo ""
    echo "⚠️  MANUAL STEP REQUIRED after first reset:"
    echo "    1. Open http://localhost:8080"
    echo "    2. Complete the install wizard (if shown)"
    echo "    3. Enable Products + Stocks modules"
    echo "    4. Set negative stock = No"
    echo "    5. Generate API key → put in .env as DOLAPIKEY="
    echo "    6. Run: bash scripts/seed.sh"
else
    echo "❌  Dolibarr did not become ready in time."
    echo "    Check logs with: docker compose logs dolibarr_web"
fi

echo ""
