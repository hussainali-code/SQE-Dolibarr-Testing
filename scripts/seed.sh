#!/bin/bash
# ============================================================
#  seed.sh — Create test warehouse + product via REST API
#  Run once after reset.sh and after DOLAPIKEY is set in .env
#  Usage: bash scripts/seed.sh
# ============================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
ENV_FILE="$PROJECT_ROOT/.env"

# Load .env
if [ ! -f "$ENV_FILE" ]; then
    echo "❌  .env file not found. Copy .env.example → .env and fill in DOLAPIKEY."
    exit 1
fi
eval "$(tr -d '\r' < "$ENV_FILE")"   # strip Windows CRLF; not "source <(...)": macOS bash 3.2 reads nothing from it
PY=$(command -v python3 || command -v python)

if [ -z "$DOLAPIKEY" ]; then
    echo "❌  DOLAPIKEY is empty in .env"
    echo "    1. Open http://localhost:8080"
    echo "    2. Log in as admin"
    echo "    3. Click your username (top right) → My Account"
    echo "    4. API key tab → Generate key → Copy → paste into .env"
    exit 1
fi

BASE="$DOLI_BASE_URL/api/index.php"
HDR_KEY="DOLAPIKEY: $DOLAPIKEY"
HDR_JSON="Content-Type: application/json"

echo ""
echo "=================================================="
echo "  SQE Dolibarr — Seed Test Data"
echo "=================================================="
echo ""

# ── 1. Create Test Warehouse ─────────────────────────────
echo "[1/3] Creating test warehouse (WH-TEST)..."
WH_RESPONSE=$(curl -s -X POST "$BASE/warehouses" \
    -H "$HDR_KEY" \
    -H "$HDR_JSON" \
    -d '{
        "ref": "WH-TEST",
        "label": "SQE Test Warehouse",
        "description": "Warehouse for SQE automated testing (24i-3029 & 24i-3073)",
        "statut": 1
    }')

echo "  Response: $WH_RESPONSE"
WAREHOUSE_ID=$(echo "$WH_RESPONSE" | "$PY" -c "import sys,json; d=json.load(sys.stdin); print(d)" 2>/dev/null || echo "")

if [[ "$WAREHOUSE_ID" =~ ^[0-9]+$ ]]; then
    echo "  ✅  Warehouse created — ID: $WAREHOUSE_ID"
else
    echo "  ⚠️   Could not parse warehouse ID. Check response above."
    echo "       If warehouse already exists, get its ID from:"
    echo "       curl -H 'DOLAPIKEY: \$DOLAPIKEY' $BASE/warehouses"
    read -p "  Enter warehouse ID manually: " WAREHOUSE_ID
fi

echo ""

# ── 2. Create Test Product ───────────────────────────────
echo "[2/3] Creating test product (SQE-CBL-05 — USB-C cable 2 m)..."
PROD_RESPONSE=$(curl -s -X POST "$BASE/products" \
    -H "$HDR_KEY" \
    -H "$HDR_JSON" \
    -d '{
        "ref": "SQE-CBL-05",
        "label": "USB-C cable 2 m",
        "type": 0,
        "status": 1,
        "status_buy": 1,
        "description": "SQE test product - do not use in production"
    }')

echo "  Response: $PROD_RESPONSE"
PRODUCT_ID=$(echo "$PROD_RESPONSE" | "$PY" -c "import sys,json; d=json.load(sys.stdin); print(d)" 2>/dev/null || echo "")

if [[ "$PRODUCT_ID" =~ ^[0-9]+$ ]]; then
    echo "  ✅  Product created — ID: $PRODUCT_ID"
else
    echo "  ⚠️   Could not parse product ID. Check response above."
    echo "       If product already exists, get its ID from:"
    echo "       curl -H 'DOLAPIKEY: \$DOLAPIKEY' $BASE/products?sqlfilters=(t.ref:=:'SQE-CBL-05')"
    read -p "  Enter product ID manually: " PRODUCT_ID
fi

echo ""

# ── 3. Verify Stock Level = 0 ────────────────────────────
echo "[3/3] Verifying initial stock level = 0..."
STOCK_RESPONSE=$(curl -s "$BASE/products/$PRODUCT_ID" -H "$HDR_KEY")
STOCK_REEL=$(echo "$STOCK_RESPONSE" | "$PY" -c "import sys,json; d=json.load(sys.stdin); print(d.get('stock_reel','?'))" 2>/dev/null || echo "?")
echo "  Current stock_reel: $STOCK_REEL (expected: 0 or null)"

echo ""

# ── 4. Write IDs to .env ─────────────────────────────────
echo "Writing PRODUCT_ID and WAREHOUSE_ID to .env..."

# Portable replace-or-append (sed -i '' only works on macOS)
set_env() {
    local tmp; tmp="$(mktemp)"
    grep -v "^$1=" "$ENV_FILE" > "$tmp" || true
    echo "$1=$2" >> "$tmp"
    mv "$tmp" "$ENV_FILE"
}
set_env PRODUCT_ID "$PRODUCT_ID"
set_env WAREHOUSE_ID "$WAREHOUSE_ID"

echo ""
echo "=================================================="
echo "  ✅  Seed complete!"
echo "  PRODUCT_ID   = $PRODUCT_ID"
echo "  WAREHOUSE_ID = $WAREHOUSE_ID"
echo ""
echo "  These have been saved to .env"
echo "  You can now run tests."
echo "=================================================="
echo ""
